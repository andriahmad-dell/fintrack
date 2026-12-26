<?php

declare(strict_types=1);

namespace FinTrack\Domain\Zakat;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;

final class ZakatEstimateService
{
    /**
     * @param list<array<string, mixed>> $sources
     * @return array{sources: list<array<string, mixed>>, result: string}
     */
    public function calculate(array $sources): array
    {
        if ($sources === [] || !array_is_list($sources)) {
            throw new ZakatValidationException('sources', 'Select at least one income source and its rate.');
        }

        $seen = [];
        $breakdown = [];
        $total = Money::fromIdr('0');
        foreach ($sources as $source) {
            if (!is_array($source)) {
                throw new ZakatValidationException('sources', 'Each selected source must be valid.');
            }
            $id = $source['id'] ?? null;
            if (!is_string($id) || preg_match('/\A(?:source|rental):([1-9][0-9]{0,19})\z/', $id, $matches) !== 1 || isset($seen[$id])) {
                throw new ZakatValidationException('sources', 'Select each valid income source only once.');
            }
            if (strlen($matches[1]) === 20 && strcmp($matches[1], '18446744073709551615') > 0) {
                throw new ZakatValidationException('sources', 'Select each valid income source only once.');
            }
            if (!in_array($source['kind'] ?? null, ['salary', 'rental', 'other', 'mixed'], true)) {
                throw new ZakatValidationException('sources', 'The income source type is invalid.');
            }
            $seen[$id] = true;
            $rate = ZakatSettingsService::rate($source['rate'] ?? null, 'rate');
            $amount = ZakatSettingsService::amount($source['amount'] ?? null, 'amount');
            $deduction = ZakatSettingsService::amount($source['deduction'] ?? null, 'deduction');
            $threshold = ZakatSettingsService::amount($source['threshold'] ?? null, 'threshold');
            $net = $amount->subtract($deduction);
            if (str_starts_with((string) $net, '-')) {
                $net = Money::fromIdr('0');
            }
            $eligible = !str_starts_with((string) $net->subtract($threshold), '-');
            try {
                $result = $eligible ? $net->applyPercentage($rate) : Money::fromIdr('0');
                $total = $total->add($result);
            } catch (InvalidArgumentException $exception) {
                throw new ZakatValidationException('rate', 'The calculated amount exceeds supported precision.');
            }
            $breakdown[] = [
                'id' => $id,
                'kind' => $source['kind'],
                'amount' => (string) $amount,
                'rate' => $rate,
                'deduction' => (string) $deduction,
                'threshold' => (string) $threshold,
                'net' => (string) $net,
                'eligible' => $eligible,
                'result' => (string) $result,
            ];
        }
        return ['sources' => $breakdown, 'result' => (string) $total];
    }

}
