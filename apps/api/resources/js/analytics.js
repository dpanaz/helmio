/**
 * Config-driven product analytics. Renders and sends nothing unless
 * window.helmioAnalytics was set by the server (ANALYTICS_PROVIDER + ANALYTICS_KEY).
 */

export function createTracker(config, sinks = {}) {
    const provider = config?.provider;
    const key = config?.key;

    return function track(event, properties = {}) {
        if (!provider || !key || !event) {
            return false;
        }

        const payload = { ...properties };

        if (provider === 'posthog' && typeof sinks.posthog === 'function') {
            sinks.posthog(event, payload);

            return true;
        }

        if (provider === 'ga4' && typeof sinks.gtag === 'function') {
            sinks.gtag(event, payload);

            return true;
        }

        return false;
    };
}

function pageContext() {
    const params = new URLSearchParams(window.location.search);
    const width = window.innerWidth || 0;

    return {
        path: window.location.pathname,
        referrer: document.referrer || '',
        utm_source: params.get('utm_source') || '',
        utm_medium: params.get('utm_medium') || '',
        utm_campaign: params.get('utm_campaign') || '',
        device: width < 768 ? 'mobile' : 'desktop',
    };
}

function propsFrom(element) {
    const props = {};

    for (const attribute of element.attributes) {
        if (!attribute.name.startsWith('data-track-')) {
            continue;
        }

        const key = attribute.name.slice('data-track-'.length).replaceAll('-', '_');
        props[key] = attribute.value;
    }

    return props;
}

function boot() {
    const config = window.helmioAnalytics || null;
    const track = createTracker(config, {
        posthog(event, payload) {
            window.posthog?.capture?.(event, payload);
        },
        gtag(event, payload) {
            window.gtag?.('event', event, payload);
        },
    });

    window.helmioTrack = track;

    const root = document.querySelector('[data-analytics-page]');
    const page = root?.getAttribute('data-analytics-page') || '';
    const variant = root?.getAttribute('data-hero-variant') || '';

    track('page_view', {
        ...pageContext(),
        variant,
    });

    if (page === 'pricing') {
        track('pricing_view', { plan: root?.getAttribute('data-plan') || '' });
    }

    if (page === 'register') {
        track('register_view', { plan: root?.getAttribute('data-plan') || '' });
    }

    if (page === 'about') {
        track('about_view', {});
    }

    if (page === 'security') {
        track('security_view', {});
    }

    const seenDepths = new Set();

    const onScroll = () => {
        const doc = document.documentElement;
        const max = doc.scrollHeight - window.innerHeight;
        const percent = max <= 0 ? 100 : Math.round((window.scrollY / max) * 100);

        for (const mark of [25, 50, 75, 100]) {
            if (percent >= mark && !seenDepths.has(mark)) {
                seenDepths.add(mark);
                track('scroll_depth', { depth: String(mark), page: page || window.location.pathname });
            }
        }
    };

    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    const sections = document.querySelectorAll('[data-section]');

    if (sections.length > 0 && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) {
                    continue;
                }

                track('section_view', {
                    section: entry.target.getAttribute('data-section') || '',
                });
                observer.unobserve(entry.target);
            }
        }, { threshold: 0.4 });

        sections.forEach((section) => observer.observe(section));
    }

    document.addEventListener('click', (event) => {
        const element = event.target instanceof Element
            ? event.target.closest('[data-track]')
            : null;

        if (!element) {
            return;
        }

        const name = element.getAttribute('data-track') || '';
        const props = propsFrom(element);
        track(name, props);

        if (name !== 'cta_click' && props.location) {
            track('cta_click', props);
        }
    }, true);

    const form = document.querySelector('[data-register-form]');

    if (form) {
        let started = false;

        form.addEventListener('focusin', () => {
            if (started) {
                return;
            }

            started = true;
            const field = document.activeElement?.getAttribute?.('name') || '';
            track('register_start', { field });
        });

        const error = form.querySelector('[data-register-error]');

        if (error) {
            track('register_error', {
                field: error.getAttribute('data-register-error') || '',
            });
        }
    }

    document.querySelectorAll('details[data-faq]').forEach((details) => {
        details.addEventListener('toggle', () => {
            if (details.open) {
                track('faq_open', { question_id: details.getAttribute('data-faq') || '' });
            }
        });
    });

    document.querySelectorAll('form[data-embedded-checkout]').forEach((checkout) => {
        checkout.addEventListener('submit', () => {
            const plan = checkout.querySelector('[name="billing_period"]')?.value || '';
            track('plan_selected', { plan, location: 'pricing' });
            track('checkout_started', { plan });
        });
    });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}
