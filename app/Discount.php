<?php
// The discount set in Admin → Rate sheet: a percentage off the room charge of every stay, for the
// nights that fall between two dates (e.g. 20% off stays in December). Bookings::quote() takes it
// off, so the booking page, new bookings, the admin's booking screens and the invoices all show it.
// Each booking keeps the discount it was booked with (bookings.discount_*), so changing or ending
// the discount later does not change bookings already made.
declare(strict_types=1);

namespace Ydr;

final class Discount
{
    public const MAX_RATE = 90;
    public const DEFAULT_LABEL = 'Discount';

    /** The discount as saved: ['rate' (0 = none), 'from', 'to' (YYYY-MM-DD, the first and last night), 'label']. */
    public static function get(): array
    {
        $s = Settings::all();
        $rate = max(0, min(self::MAX_RATE, (int) ($s['discount_rate'] ?? 0)));
        $from = (string) ($s['discount_from'] ?? '');
        $to = (string) ($s['discount_to'] ?? '');
        if (!Bookings::isDate($from) || !Bookings::isDate($to) || $to < $from) $rate = 0;
        $label = trim((string) ($s['discount_label'] ?? ''));
        return ['rate' => $rate, 'from' => $from, 'to' => $to, 'label' => $label !== '' ? $label : self::DEFAULT_LABEL];
    }

    /** Admin → Rate sheet: save the discount (rate 0 or empty switches it off). Returns it as saved. */
    public static function save(array $in): array
    {
        $raw = $in['rate'] ?? 0;
        $rate = $raw === '' || $raw === null ? 0 : filter_var($raw, FILTER_VALIDATE_INT);
        if ($rate === false || $rate < 0 || $rate > self::MAX_RATE) throw new BookingError('The discount must be a whole percentage from 0 to ' . self::MAX_RATE . '.');
        $from = trim((string) ($in['from'] ?? ''));
        $to = trim((string) ($in['to'] ?? ''));
        $label = trim(preg_replace('/\s+/', ' ', (string) ($in['label'] ?? '')) ?? '');
        if (mb_strlen($label) > 60) throw new BookingError('Keep the discount name to 60 characters.');
        if ($rate > 0) {
            if (!Bookings::isDate($from) || !Bookings::isDate($to)) throw new BookingError('Choose the first and last night the discount covers.');
            if ($to < $from) throw new BookingError('The last night must be on or after the first night.');
        }
        Settings::set(['discount_rate' => $rate, 'discount_from' => $rate > 0 ? $from : '', 'discount_to' => $rate > 0 ? $to : '', 'discount_label' => $label]);
        return self::get();
    }

    /** For the booking page (window.BOOT.discount): the discount while it is set, else null. */
    public static function boot(): ?array
    {
        $d = self::get();
        return $d['rate'] > 0 ? $d : null;
    }

    /**
     * How many nights of a stay fall in the discount period: [in the period, of all]. A day visit
     * counts as one night on its date.
     */
    public static function nightsIn(array $d, string $checkIn, int $nights, bool $dayOut = false): array
    {
        $of = $dayOut ? 1 : max(0, $nights);
        if (($d['rate'] ?? 0) <= 0 || !Bookings::isDate($checkIn) || $of === 0) return [0, $of];
        $in = 0;
        for ($i = 0; $i < $of; $i++) {
            $night = Bookings::addDays($checkIn, $i);
            if ($night >= $d['from'] && $night <= $d['to']) $in++;
        }
        return [$in, $of];
    }

    /**
     * What the discount takes off a room charge of $base: ['rate', 'label', 'nights' (in the period),
     * 'of' (all nights), 'amount'], or null when nothing comes off. Only the nights in the period
     * are discounted: a 3-night stay with 2 nights in the period gets the rate off 2/3 of $base.
     */
    public static function on(array $d, int $base, string $checkIn, int $nights, bool $dayOut = false): ?array
    {
        if ($base <= 0 || ($d['rate'] ?? 0) <= 0) return null;
        [$in, $of] = self::nightsIn($d, $checkIn, $nights, $dayOut);
        if ($in === 0) return null;
        $amount = (int) round($base * $d['rate'] / 100 * $in / $of);
        if ($amount <= 0) return null;
        return ['rate' => (int) $d['rate'], 'label' => (string) ($d['label'] ?? self::DEFAULT_LABEL), 'nights' => $in, 'of' => $of, 'amount' => $amount];
    }

    /** "Christmas offer · 20% off" (and "· 2 of 3 nights" when only some nights are in the period). */
    public static function describe(string $label, int $rate, int $nights = 0, int $of = 0): string
    {
        $s = ($label !== '' ? $label : self::DEFAULT_LABEL) . " · $rate% off";
        if ($of > 1 && $nights > 0 && $nights < $of) $s .= " · $nights of $of nights";
        return $s;
    }
}
