<?php

namespace App\Services\Statements;

use RuntimeException;
use Throwable;

class StatementExtractionService
{
    public function __construct(
        private readonly PdfTextExtractor $pdfText,
        private readonly StatementHoldingsParser $parser,
        private readonly OpenAiStatementExtractor $openAi,
    ) {}

    /**
     * @return array<int, array{symbol: ?string, name: string, quantity: float, value: float, account_type: string}>
     */
    public function extract(string $path, string $filename): array
    {
        $failures = [];

        if ((string) config('ai.portfolio_chat_provider') === 'openai') {
            try {
                $rows = $this->openAi->extract($path, $filename);
                if ($rows !== []) {
                    return $rows;
                }
                $failures[] = 'The statement reader did not find any holdings.';
            } catch (Throwable $exception) {
                report($exception);
                $failures[] = 'The statement reader could not finish.';
            }
        }

        try {
            $rows = $this->parser->parse($this->pdfText->extract($path));
            if ($rows !== []) {
                return $rows;
            }
        } catch (Throwable $exception) {
            report($exception);
            $failures[] = 'The PDF text could not be read.';
        }

        throw new RuntimeException(
            'Helmio could not find holdings in this PDF. Use a statement that lists positions as text, or connect the brokerage instead. '
            .($failures[0] ?? ''),
        );
    }
}
