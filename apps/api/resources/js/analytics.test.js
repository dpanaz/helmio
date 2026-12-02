import assert from 'node:assert/strict';
import test from 'node:test';
import { createTracker } from './analytics.js';

test('tracker does nothing when the provider or key is missing', () => {
    const calls = [];
    const track = createTracker({ provider: '', key: '' }, {
        posthog: (event) => calls.push(event),
    });

    assert.equal(track('page_view', { path: '/' }), false);
    assert.deepEqual(calls, []);

    const unset = createTracker(null, {
        posthog: (event) => calls.push(event),
    });

    assert.equal(unset('cta_click', { location: 'nav' }), false);
    assert.deepEqual(calls, []);
});

test('posthog tracker forwards the event and properties', () => {
    const calls = [];
    const track = createTracker({ provider: 'posthog', key: 'phc_test' }, {
        posthog: (event, properties) => calls.push({ event, properties }),
    });

    assert.equal(track('cta_click', { location: 'hero', label: 'Start free trial' }), true);
    assert.deepEqual(calls, [{
        event: 'cta_click',
        properties: { location: 'hero', label: 'Start free trial' },
    }]);
});

test('ga4 tracker uses gtag and ignores the other sink', () => {
    const calls = [];
    const track = createTracker({ provider: 'ga4', key: 'G-TEST' }, {
        posthog: () => calls.push('posthog'),
        gtag: (event, properties) => calls.push({ event, properties }),
    });

    assert.equal(track('plan_selected', { plan: 'annual' }), true);
    assert.deepEqual(calls, [{
        event: 'plan_selected',
        properties: { plan: 'annual' },
    }]);
});
