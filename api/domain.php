<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

final class BookingService
{
    public function quote(int $roomId, string $startsAt, int $duration, array $serviceIds = [], ?string $promoCode = null, ?int $excludeBookingId = null): array
    {
        if ($duration < 1 || $duration > 12) {
            out(['message' => 'Duration must be between 1 and 12 hours.'], 422);
        }
        $start = $this->date($startsAt);
        if ($start <= new DateTimeImmutable()) {
            out(['message' => 'Choose a future date and time.'], 422);
        }
        $roomQuery = db()->prepare('SELECT id, name, hourly_rate FROM rooms WHERE id = ? AND is_active = 1');
        $roomQuery->execute([$roomId]);
        $room = $roomQuery->fetch();
        if (!$room) {
            out(['message' => 'Room not found.'], 404);
        }
        $this->assertAvailable($roomId, $start, $duration, $excludeBookingId);

        $hourly = (float) $room['hourly_rate'];
        $base = 0.0;
        $hours = [];
        for ($i = 0; $i < $duration; $i++) {
            $hour = $start->modify('+' . $i . ' hours');
            $isWeekend = (int) $hour->format('N') >= 6;
            $time = $hour->format('H:i:s');
            $rule = db()->prepare("SELECT multiplier FROM pricing_rules WHERE is_active = 1 AND day_type IN (?, 'any') AND starts_at <= ? AND ends_at > ? ORDER BY priority DESC LIMIT 1");
            $rule->execute([$isWeekend ? 'weekend' : 'weekday', $time, $time]);
            $multiplier = (float) ($rule->fetchColumn() ?: 1.0);
            $line = round($hourly * $multiplier, 2);
            $base += $line;
            $hours[] = ['at' => $hour->format('Y-m-d H:i:s'), 'hourly_rate' => $line];
        }

        $services = [];
        $serviceTotal = 0.0;
        $serviceIds = array_values(array_unique(array_filter(array_map('intval', $serviceIds), static fn(int $id): bool => $id > 0)));
        if ($serviceIds) {
            $marks = implode(',', array_fill(0, count($serviceIds), '?'));
            $query = db()->prepare("SELECT id, name, price FROM services WHERE is_active = 1 AND id IN ($marks) ORDER BY id");
            $query->execute($serviceIds);
            $services = $query->fetchAll();
            if (count($services) !== count($serviceIds)) {
                out(['message' => 'One or more selected services are unavailable.'], 422);
            }
            foreach ($services as $service) $serviceTotal += (float) $service['price'];
        }

        $discount = 0.0;
        $promo = null;
        if ($promoCode !== null && trim($promoCode) !== '') {
            $query = db()->prepare("SELECT id, code, discount_type, discount_value FROM promo_codes WHERE code = ? AND is_active = 1 AND valid_from <= NOW() AND valid_until >= NOW() AND (usage_limit IS NULL OR usage_count < usage_limit OR id = (SELECT promo_id FROM bookings WHERE id = ?))");
            $query->execute([strtoupper(trim($promoCode)), $excludeBookingId ?? 0]);
            $promo = $query->fetch();
            if (!$promo) out(['field' => 'promo_code', 'message' => 'Promo code is invalid or expired.'], 422);
            $subtotal = $base + $serviceTotal;
            $discount = $promo['discount_type'] === 'percent'
                ? round($subtotal * min((float) $promo['discount_value'], 100) / 100, 2)
                : min($subtotal, (float) $promo['discount_value']);
        }

        return [
            'room' => $room,
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'duration_hours' => $duration,
            'hours' => $hours,
            'services' => $services,
            'base_amount' => round($base, 2),
            'services_amount' => round($serviceTotal, 2),
            'discount_amount' => round($discount, 2),
            'total_price' => round(max(0, $base + $serviceTotal - $discount), 2),
            'promo' => $promo ? ['id' => (int)$promo['id'], 'code' => $promo['code'], 'type' => $promo['discount_type'], 'value' => $promo['discount_value']] : null,
        ];
    }

    public function assertAvailable(int $roomId, DateTimeImmutable $start, int $duration, ?int $excludeBookingId = null): void
    {
        $reason = $this->unavailableReason($roomId, $start, $duration, $excludeBookingId);
        if ($reason !== null) out(['message' => $reason], 409);
    }

    public function unavailableReason(int $roomId, DateTimeImmutable $start, int $duration, ?int $excludeBookingId = null): ?string
    {
        $end = $start->modify('+' . $duration . ' hours');
        $schedule = db()->prepare('SELECT open_time, close_time, is_closed FROM room_schedule WHERE room_id = ? AND weekday = ?');
        $schedule->execute([$roomId, (int) $start->format('N') - 1]);
        $hours = $schedule->fetch();
        if (!$hours || (int) $hours['is_closed'] === 1 || $start->format('Y-m-d') !== $end->format('Y-m-d') || $start->format('H:i:s') < $hours['open_time'] || $end->format('H:i:s') > $hours['close_time']) {
            return 'The selected time is outside this room schedule.';
        }
        $sql = "SELECT id FROM bookings WHERE room_id = ? AND status IN ('new','scheduled') AND starts_at < ? AND TIMESTAMPADD(HOUR, duration_hours, starts_at) > ?";
        $params = [$roomId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')];
        if ($excludeBookingId !== null) { $sql .= ' AND id <> ?'; $params[] = $excludeBookingId; }
        $query = db()->prepare($sql . ' LIMIT 1');
        $query->execute($params);
        if ($query->fetch()) return 'This room is already booked for the selected time.';
        $blocked = db()->prepare('SELECT id FROM room_blocks WHERE room_id = ? AND starts_at < ? AND ends_at > ? LIMIT 1');
        $blocked->execute([$roomId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
        if ($blocked->fetch()) return 'The room is unavailable during the selected time.';
        return null;
    }

    public function date(string $value): DateTimeImmutable
    {
        try { return new DateTimeImmutable($value); }
        catch (Throwable) { out(['field' => 'starts_at', 'message' => 'Invalid date and time.'], 422); }
    }
}

final class NotificationService
{
    public static function create(int $userId, ?int $bookingId, string $type, string $title, string $body): void
    {
        $query = db()->prepare('INSERT INTO notifications(user_id,booking_id,type,title,body) VALUES(?,?,?,?,?)');
        $query->execute([$userId, $bookingId, $type, $title, $body]);
    }
}
