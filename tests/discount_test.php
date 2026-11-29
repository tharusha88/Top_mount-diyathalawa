<?php
// The Rate sheet discount (app/Discount.php): a percentage off the room charge of every stay, for
// the nights between two dates. Runs on a THROWAWAY SQLite database, like bookings_test.php:
//   php tests/discount_test.php
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/topmountain-test-' . bin2hex(random_bytes(4));
mkdir($tmp);
putenv("DATA_DIR=$tmp");
putenv('YDR_TEST_SEED=' . __DIR__ . '/seed.php');
putenv('SMTP_HOST=');
putenv('DB_CONNECTION=sqlite');
require dirname(__DIR__) . '/app/bootstrap.php';

use Ydr\Bookings as B;
use Ydr\BookingError;
use Ydr\Discount;

$pass = 0;
$fail = 0;
function test(string $name, callable $fn): void
{
    global $pass, $fail;
    try { $fn(); $pass++; echo "✔ $name\n"; }
    catch (Throwable $e) { $fail++; echo "✖ $name\n    " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n"; }
}
function eq($a, $b, string $msg = ''): void
{
    if ($a !== $b) throw new Exception(($msg ? "$msg: " : '') . 'expected ' . var_export($b, true) . ', got ' . var_export($a, true));
}
function throws(callable $fn, string $match): void
{
    try { $fn(); } catch (BookingError $e) {
        if (!preg_match($match, $e->getMessage())) throw new Exception("error '{$e->getMessage()}' does not match $match");
        return;
    }
    throw new Exception("expected an error matching $match");
}

$t = B::today();
$d = fn (int $n) => B::addDays($t, $n);
$guest = ['guestName' => 'Test Guest', 'guestEmail' => 'guest@example.com', 'guestPhone' => '+94 77 123 4567', 'guestIdNo' => '199012345678'];
$price = fn (string $slug) => (int) B::getRoom($slug)['price']; // room only, a night
$pkg = fn (string $name) => current(array_filter(B::listPackages(true), fn ($p) => $p['name'] === $name));
// the discount covers the nights from day 100 to day 109 (ten nights)
$on = fn () => Discount::save(['rate' => 20, 'label' => 'Christmas offer', 'from' => $d(100), 'to' => $d(109)]);

test('no discount is set at first, and quotes are unchanged', function () use ($d, $price) {
    eq(Discount::get()['rate'], 0);
    eq(Discount::boot(), null);
    $q = B::quote('room', B::getRoom('kitul-canopy-cabin'), null, 2, 0, 0, false, false, [], [], 'RO', null, $d(100));
    eq([$q['discount'], $q['total']], [null, $price('kitul-canopy-cabin') * 2]);
});

test('saving checks the rate and the dates; a rate of 0 switches it off', function () use ($d, $on) {
    throws(fn () => Discount::save(['rate' => 95, 'from' => $d(1), 'to' => $d(2)]), '/0 to 90/');
    throws(fn () => Discount::save(['rate' => 'ten', 'from' => $d(1), 'to' => $d(2)]), '/whole percentage/');
    throws(fn () => Discount::save(['rate' => 20]), '/first and last night/');
    throws(fn () => Discount::save(['rate' => 20, 'from' => $d(5), 'to' => $d(4)]), '/on or after/');
    eq(Discount::save(['rate' => 0, 'label' => 'Later']), ['rate' => 0, 'from' => '', 'to' => '', 'label' => 'Later']);
    eq($on(), ['rate' => 20, 'from' => $d(100), 'to' => $d(109), 'label' => 'Christmas offer']);
    eq(Discount::boot()['rate'], 20, 'the booking page gets it');
    eq(Discount::save(['rate' => 20, 'from' => $d(100), 'to' => $d(109), 'label' => ''])['label'], 'Discount', 'no name: "Discount"');
    $on();
});

test('a stay inside the period: the rate comes off the room charge, and the booking keeps it', function () use ($guest, $d, $price) {
    $full = $price('kitul-canopy-cabin') * 3;
    $b = B::createBooking($guest + ['room' => 'kitul-canopy-cabin', 'checkIn' => $d(101), 'checkOut' => $d(104)]);
    eq([$b['totalAmount'], $b['discountRate'], $b['discountLabel'], $b['discountAmount']], [$full - (int) round($full * .2), 20, 'Christmas offer', (int) round($full * .2)]);
    // the invoice lists the stay at full price, then the discount
    eq(array_sum(array_column(B::priceLines($b), 'amount')), $full);
    $html = Ydr\Docs::invoiceHtml($b);
    eq(str_contains($html, 'Christmas offer · 20% off'), true, 'the invoice names the discount');
});

test('only the nights in the period are discounted', function () use ($guest, $d, $price) {
    // nights 108, 109 (in) and 110 (out): 2 of 3 nights
    $full = $price('weera-canopy-cabin') * 3;
    $b = B::createBooking($guest + ['room' => 'weera-canopy-cabin', 'checkIn' => $d(108), 'checkOut' => $d(111)]);
    $off = (int) round($full * 20 / 100 * 2 / 3);
    eq([$b['discountAmount'], $b['totalAmount']], [$off, $full - $off]);
    eq(Discount::describe('Christmas offer', 20, 2, 3), 'Christmas offer · 20% off · 2 of 3 nights');
    // a stay outside the period pays the full price
    $out = B::createBooking($guest + ['room' => 'weera-canopy-cabin', 'checkIn' => $d(120), 'checkOut' => $d(122)]);
    eq([$out['discountAmount'], $out['totalAmount']], [0, $price('weera-canopy-cabin') * 2]);
});

test('extras and agreed rates are not discounted; a typed total is the price', function () use ($guest, $d, $price) {
    $room = $price('kumbuk-treehouse') * 2;
    $b = B::createBooking($guest + ['room' => 'kumbuk-treehouse', 'checkIn' => $d(102), 'checkOut' => $d(104), 'partyArea' => true]);
    eq([$b['discountAmount'], $b['totalAmount']], [(int) round($room * .2), $room - (int) round($room * .2) + 15000 * 2], 'the party area is at full price');
    $agreed = B::createBooking(['guestName' => 'Agreed', 'roomId' => B::getRoom('mara-pool-villa')['id'], 'checkIn' => $d(102), 'checkOut' => $d(104),
        'source' => 'phone', 'status' => 'confirmed', 'rateRoom' => 10000], true, 'admin');
    eq([$agreed['discountAmount'], $agreed['totalAmount']], [0, 20000], 'an agreed rate is already the guest\'s price');
    $listed = B::createBooking(['guestName' => 'Phone', 'roomId' => B::getRoom('hora-pool-villa')['id'], 'checkIn' => $d(102), 'checkOut' => $d(103), 'source' => 'phone'], true, 'admin');
    eq($listed['discountAmount'], (int) round($price('hora-pool-villa') * .2), 'admin bookings at list price get it too');
    $typed = B::createBooking(['guestName' => 'Typed', 'roomId' => B::getRoom('domba-pool-villa')['id'], 'checkIn' => $d(102), 'checkOut' => $d(103), 'source' => 'phone', 'totalAmount' => 5000], true, 'admin');
    eq([$typed['discountAmount'], $typed['totalAmount']], [0, 5000]);
    eq(B::updateBooking($listed['id'], ['totalAmount' => 7000])['discountAmount'], 0, 'typing a total clears it');
});

test('a coupon comes off the room charge after the discount', function () use ($guest, $d, $price) {
    Ydr\Coupons::create(['code' => 'xmas10', 'type' => 'percent', 'value' => 10], 'admin');
    $full = $price('na-treehouse') * 2;
    $b = B::createBooking($guest + ['room' => 'na-treehouse', 'checkIn' => $d(105), 'checkOut' => $d(107), 'couponCode' => 'XMAS10']);
    $disc = (int) round($full * .2);
    $coupon = (int) round(($full - $disc) * .1);
    eq([$b['discountAmount'], $b['couponDiscount'], $b['totalAmount']], [$disc, $coupon, $full - $disc - $coupon]);
    eq(array_sum(array_column(B::priceLines($b), 'amount')), $full, 'invoice lines at full price');
});

test('changing or ending the discount leaves bookings already made as they are', function () use ($guest, $d) {
    $b = B::createBooking($guest + ['room' => 'dahara-honeymoon-hideaway', 'checkIn' => $d(100), 'checkOut' => $d(101)]);
    Discount::save(['rate' => 50, 'label' => 'Flash sale', 'from' => $d(100), 'to' => $d(109)]);
    $again = B::getBooking($b['id']);
    eq([$again['totalAmount'], $again['discountRate'], $again['discountAmount']], [$b['totalAmount'], 20, $b['discountAmount']]);
    Discount::save(['rate' => 0]);
    eq(B::getBooking($b['id'])['totalAmount'], $b['totalAmount']);
    Discount::save(['rate' => 20, 'label' => 'Christmas offer', 'from' => $d(100), 'to' => $d(109)]);
});

test('moving a booking re-prices it for the nights now in the period', function () use ($guest, $d, $price) {
    $one = $price('yodha-family-lodge');
    $b = B::createBooking($guest + ['room' => 'yodha-family-lodge', 'checkIn' => $d(130), 'checkOut' => $d(132)]);
    eq($b['discountAmount'], 0);
    $in = B::updateBooking($b['id'], ['checkIn' => $d(100), 'checkOut' => $d(102)]);
    eq([$in['discountAmount'], $in['totalAmount']], [(int) round($one * 2 * .2), $one * 2 - (int) round($one * 2 * .2)], 'moved into the period');
    $out = B::updateBooking($b['id'], ['checkIn' => $d(140), 'checkOut' => $d(142)]);
    eq([$out['discountAmount'], $out['discountRate'], $out['totalAmount']], [0, 0, $one * 2], 'moved out again');
});

test('per-person stays and day visits: per night in the period, the visit on its date', function () use ($guest, $d, $pkg) {
    $fb = $pkg('Full board');
    $full = ($fb['priceAdult'] * 2) * 2;
    $g = B::createBooking($guest + ['kind' => 'per_person', 'packageId' => $fb['id'], 'checkIn' => $d(109), 'checkOut' => $d(111), 'adults' => 2]);
    eq([$g['discountAmount'], $g['totalAmount']], [(int) round($full * .2 / 2), $full - (int) round($full * .2 / 2)], 'one of two nights');
    $day = $pkg('Day out');
    $q = B::quote('day_out', null, $day, 0, 2, 0, false, false, [], [], 'RO', null, $d(103));
    eq($q['discount']['amount'], (int) round($day['priceAdult'] * 2 * .2));
    eq(B::quote('day_out', null, $day, 0, 2, 0, false, false, [], [], 'RO', null, $d(99))['discount'], null, 'the day before the period');
});

echo "\n$pass passed, $fail failed  (test database: $tmp)\n";
exit($fail ? 1 : 0);
