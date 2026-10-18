<?php

namespace App\Services;

use ArrayAccess;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use JsonSerializable;
use Stringable;

class MarketStatus implements ArrayAccess, JsonSerializable, Stringable
{
    public string $status;

    public ?string $session;

    public bool $isOpen;

    public string $message;

    public string $badge;

    public ?CarbonInterface $nextOpen;

    public ?string $nextOpenFormatted;

    public function __construct(
        string $status,
        ?string $session,
        bool $isOpen,
        string $message,
        string $badge,
        ?CarbonInterface $nextOpen = null,
        ?string $nextOpenFormatted = null
    ) {
        $this->status = $status;
        $this->session = $session;
        $this->isOpen = $isOpen;
        $this->message = $message;
        $this->badge = $badge;
        $this->nextOpen = $nextOpen;
        $this->nextOpenFormatted = $nextOpenFormatted;
    }

    public function __toString(): string
    {
        return $this->status;
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'label' => $this->status,
            'session' => $this->session,
            'is_open' => $this->isOpen,
            'message' => $this->message,
            'badge' => $this->badge,
            'next_open' => $this->nextOpenFormatted ?? ($this->nextOpen ? $this->nextOpen->toIso8601String() : null),
            'next_open_iso' => $this->nextOpen ? $this->nextOpen->toIso8601String() : null,
            'next_open_formatted' => $this->nextOpenFormatted,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function offsetExists(mixed $offset): bool
    {
        return in_array($offset, ['status', 'label', 'session', 'is_open', 'isOpen', 'message', 'badge', 'next_open', 'nextOpen', 'next_open_formatted', 'nextOpenFormatted', 'next_open_iso'], true);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return match ($offset) {
            'status', 'label' => $this->status,
            'session' => $this->session,
            'is_open', 'isOpen' => $this->isOpen,
            'message' => $this->message,
            'badge' => $this->badge,
            'next_open', 'nextOpen' => $this->nextOpenFormatted ?? ($this->nextOpen ? $this->nextOpen->toIso8601String() : null),
            'next_open_formatted', 'nextOpenFormatted' => $this->nextOpenFormatted,
            'next_open_iso' => $this->nextOpen ? $this->nextOpen->toIso8601String() : null,
            default => null,
        };
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}
}

class MarketStatusService
{
    public const TIMEZONE = 'Asia/Jakarta';

    protected static array $dayNames = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    protected static array $monthNames = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    public static function formatIndonesianDate(CarbonInterface $date): string
    {
        $dayName = self::$dayNames[$date->dayOfWeek] ?? '';
        $monthName = self::$monthNames[$date->month] ?? '';

        return "{$dayName} {$date->day} {$monthName} {$date->year}";
    }

    public static function isOpen(?CarbonInterface $now = null): bool
    {
        return self::getStatus($now)->isOpen;
    }

    public static function getStatus(?CarbonInterface $now = null): MarketStatus
    {
        $dt = $now ? $now->copy()->setTimezone(self::TIMEZONE) : Carbon::now(self::TIMEZONE);
        $holidays = config('market.holidays', []);
        $sessions = config('market.trading_sessions', [
            'mon_thu' => [
                'session_1' => ['start' => '09:00', 'end' => '12:00'],
                'session_2' => ['start' => '13:30', 'end' => '15:49'],
            ],
            'friday' => [
                'session_1' => ['start' => '09:00', 'end' => '11:30'],
                'session_2' => ['start' => '14:00', 'end' => '15:49'],
            ],
        ]);

        $dateStr = $dt->format('Y-m-d');
        $timeStr = $dt->format('H:i');
        $dayOfWeek = $dt->dayOfWeek; // 0 = Sunday, 6 = Saturday

        $isWeekend = ($dayOfWeek === Carbon::SATURDAY || $dayOfWeek === Carbon::SUNDAY);
        $isHoliday = in_array($dateStr, $holidays, true);

        // Cari jadwal sesi hari ini jika hari kerja
        $daySessions = null;
        if (! $isWeekend && ! $isHoliday) {
            if ($dayOfWeek >= Carbon::MONDAY && $dayOfWeek <= Carbon::THURSDAY) {
                $daySessions = $sessions['mon_thu'] ?? null;
            } elseif ($dayOfWeek === Carbon::FRIDAY) {
                $daySessions = $sessions['friday'] ?? null;
            }
        }

        if ($daySessions) {
            $s1Start = $daySessions['session_1']['start'] ?? '09:00';
            $s1End = $daySessions['session_1']['end'] ?? '12:00';
            $s2Start = $daySessions['session_2']['start'] ?? '13:30';
            $s2End = $daySessions['session_2']['end'] ?? '15:49';

            // Dalam Sesi I
            if ($timeStr >= $s1Start && $timeStr <= $s1End) {
                return new MarketStatus(
                    status: 'Buka',
                    session: 'Sesi I',
                    isOpen: true,
                    message: 'Pasar buka (Sesi I)',
                    badge: 'Buka (Sesi I)',
                );
            }

            // Istirahat siang
            if ($timeStr > $s1End && $timeStr < $s2Start) {
                return new MarketStatus(
                    status: 'Istirahat',
                    session: null,
                    isOpen: false,
                    message: "Pasar istirahat, buka kembali Sesi II {$s2Start}",
                    badge: 'Istirahat',
                );
            }

            // Dalam Sesi II
            if ($timeStr >= $s2Start && $timeStr <= $s2End) {
                return new MarketStatus(
                    status: 'Buka',
                    session: 'Sesi II',
                    isOpen: true,
                    message: 'Pasar buka (Sesi II)',
                    badge: 'Buka (Sesi II)',
                );
            }
        }

        // Jika sampai di sini, pasar TUTUP.
        // Cari pembukaan berikutnya (hari bursa terdekat di masa depan)
        $nextOpen = self::findNextOpenDate($dt, $holidays);
        $nextOpenFormatted = self::formatIndonesianDate($nextOpen);
        $message = "Pasar tutup, buka kembali {$nextOpenFormatted}";

        return new MarketStatus(
            status: 'Tutup',
            session: null,
            isOpen: false,
            message: $message,
            badge: 'Tutup',
            nextOpen: $nextOpen,
            nextOpenFormatted: $nextOpenFormatted
        );
    }

    public static function findNextOpenDate(CarbonInterface $dt, array $holidays): CarbonInterface
    {
        $cursor = $dt->copy();

        // Jika hari ini adalah hari kerja bursa dan sebelum 09:00, buka hari ini
        $isWeekend = ($cursor->dayOfWeek === Carbon::SATURDAY || $cursor->dayOfWeek === Carbon::SUNDAY);
        $isHoliday = in_array($cursor->format('Y-m-d'), $holidays, true);
        if (! $isWeekend && ! $isHoliday && $cursor->format('H:i') < '09:00') {
            return $cursor->setTime(9, 0, 0);
        }

        // Jika sudah lewat jam bursa atau akhir pekan/libur, cari hari kerja berikutnya
        for ($i = 1; $i <= 30; $i++) {
            $candidate = $cursor->copy()->addDays($i)->setTime(9, 0, 0);
            if ($candidate->dayOfWeek === Carbon::SATURDAY || $candidate->dayOfWeek === Carbon::SUNDAY) {
                continue;
            }
            if (in_array($candidate->format('Y-m-d'), $holidays, true)) {
                continue;
            }

            return $candidate;
        }

        return $cursor->copy()->next(Carbon::MONDAY)->setTime(9, 0, 0);
    }
}
