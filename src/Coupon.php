<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** A code that makes an order cheaper. No page shows the codes: a visitor has to know one. */
final readonly class Coupon
{
    /**
     * @param float $percent what comes off the total; with 0 it is `$amount`
     * @param int $amount in the smallest unit of the currency
     * @param string $until the last day, such as 2027-05-31; empty for no end
     * @param int $most how many orders can use it; 0 for any number
     */
    public function __construct(public string $code, public float $percent = 0.0, public int $amount = 0, public string $until = '', public int $most = 0) {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);

        return new self(
            Stored::text($stored['code'] ?? ''),
            min(100.0, max(0.0, Stored::decimal($stored['percent'] ?? 0) ?? 0.0)),
            Stored::number($stored['amount'] ?? 0),
            Stored::text($stored['until'] ?? ''),
            Stored::number($stored['most'] ?? 0),
        );
    }

    /** `SPRING | 10% | 2027-05-31 | 100`. With anything unreadable in it, it takes nothing off and can't be used. */
    public static function written(string $line, Currency $currency): self
    {
        $parts = array_map(trim(...), explode('|', $line));
        [$code, $off, $until, $most] = [$parts[0], $parts[1] ?? '', $parts[2] ?? '', $parts[3] ?? ''];
        $code = mb_substr($code, 0, 100);
        if (count($parts) > 4 || ($until !== '' && !Checker::written($until, 'Y-m-d')) || preg_match('/^\d{0,9}$/D', $most) !== 1) {
            return new self($code);
        }
        $percent = preg_match('/^(\d{1,3}(?:\.\d+)?)\s*%$/D', $off, $found) === 1 ? min(100.0, (float) $found[1]) : 0.0;

        return new self($code, $percent, is_numeric($off) ? max(0, $currency->smallest((float) $off) ?? 0) : 0, $until, (int) $most);
    }

    /** @return array<string, float|int|string> */
    public function stored(): array
    {
        return ['code' => $this->code, 'percent' => $this->percent, 'amount' => $this->amount, 'until' => $this->until, 'most' => $this->most];
    }

    public function line(Currency $currency): string
    {
        $off = $this->percent > 0.0 ? "{$this->percent}%" : number_format($currency->amount($this->amount), $currency->decimals, '.', '');

        return "{$this->code} | {$off}" . match (true) {
            $this->most > 0 => " | {$this->until} | {$this->most}",
            $this->until !== '' => " | {$this->until}",
            default => '',
        };
    }

    /** @param int $used how many orders have used it already */
    public function usable(string $today, int $used): bool
    {
        return ($this->percent > 0.0 || $this->amount > 0) && ($this->until === '' || $today <= $this->until) && ($this->most === 0 || $used < $this->most);
    }

    public function off(int $sum): int
    {
        return $this->percent > 0.0 ? (int) round((float) $sum * $this->percent / 100.0) : $this->amount;
    }
}
