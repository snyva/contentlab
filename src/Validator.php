<?php
declare(strict_types=1);
namespace ContentLab;

use DateTimeImmutable;

final class Validator
{
    public static function fail(string $field, string $message): never
    {
        throw new ApiException(400, $message, $field);
    }

    public static function text(mixed $value, string $field, int $min=0, int $max=10000, bool $trim=true): string
    {
        if (!is_string($value) || str_contains($value, "\0")) self::fail($field, 'Expected a valid text value.');
        $value = $trim ? trim($value) : $value;
        $length = mb_strlen($value);
        if ($length < $min || $length > $max) self::fail($field, "Length must be between $min and $max characters.");
        return $value;
    }

    public static function int(mixed $value, string $field, int $min=1, int $max=PHP_INT_MAX): int
    {
        if ((!is_int($value) && !is_string($value)) || filter_var($value, FILTER_VALIDATE_INT) === false) self::fail($field, 'Expected an integer.');
        $number = (int)$value;
        if ($number < $min || $number > $max) self::fail($field, "Value must be between $min and $max.");
        return $number;
    }

    public static function number(mixed $value, string $field, float $min=0, float $max=99999999.99): float
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) || !is_numeric($value)) self::fail($field, 'Expected a number.');
        $number = (float)$value;
        if (!is_finite($number) || $number < $min || $number > $max) self::fail($field, 'Number out of range.');
        return $number;
    }

    public static function choice(mixed $value, string $field, array $allowed): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) self::fail($field, 'Invalid value.');
        return $value;
    }

    public static function phone(mixed $value): string
    {
        $phone = self::text($value, 'phone', 12, 12);
        if (!preg_match('/^\+7[0-9]{10}$/D', $phone)) self::fail('phone', 'Phone format: +79991234567.');
        return $phone;
    }

    public static function email(mixed $value): string
    {
        $email = self::text($value, 'email', 3, 254);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) self::fail('email', 'Enter a valid email address.');
        return $email;
    }

    public static function fullName(mixed $value): string
    {
        $name = self::text($value, 'full_name', 3, 160);
        if (!preg_match('/^[\p{L} -]+$/uD', $name)) self::fail('full_name', 'Enter a valid full name.');
        return $name;
    }

    public static function date(mixed $value, string $field='date'): DateTimeImmutable
    {
        return self::parse($value, $field, ['Y-m-d']);
    }

    public static function dateTime(mixed $value, string $field='starts_at', bool $future=false): DateTimeImmutable
    {
        $dt = self::parse($value, $field, ['Y-m-d\\TH:i','Y-m-d H:i','Y-m-d\\TH:i:s','Y-m-d H:i:s']);
        if ($future && $dt <= new DateTimeImmutable()) self::fail($field, 'Choose a future date and time.');
        return $dt;
    }

    public static function time(mixed $value, string $field): string
    {
        return self::parse($value, $field, ['H:i','H:i:s'])->format('H:i:s');
    }

    private static function parse(mixed $value, string $field, array $formats): DateTimeImmutable
    {
        if (!is_string($value) || str_contains($value, "\0")) self::fail($field, 'Invalid date or time.');
        foreach ($formats as $format) {
            $dt = DateTimeImmutable::createFromFormat('!' . $format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($dt && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) && $dt->format($format) === $value) return $dt;
        }
        self::fail($field, 'Invalid date or time.');
    }

    public static function serviceIds(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value)>100) self::fail('service_ids','Invalid service list.');
        return array_values(array_unique(array_map(static fn($id)=>self::int($id,'service_ids'), $value)));
    }

    public static function photos(mixed $files): array
    {
        if (!is_array($files) || !is_array($files['name'] ?? null)) self::fail('files','Select image files.');
        $count = count($files['name']);
        if ($count < 1 || $count > 8) self::fail('files','Upload 1-8 images.');
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $result = [];
        foreach (array_keys($files['name']) as $i) {
            $tmp = $files['tmp_name'][$i] ?? '';
            $size = $files['size'][$i] ?? 0;
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_int($size) || $size<1 || $size>8*1024*1024 || !is_string($tmp) || !is_uploaded_file($tmp)) self::fail('files','Each image must upload successfully and be at most 8 MB.');
            $mime = $finfo->file($tmp);
            if (!isset($extensions[$mime])) self::fail('files','Use JPG, PNG or WebP images.');
            $dimensions = @getimagesize($tmp);
            if (!$dimensions || $dimensions[0]<64 || $dimensions[1]<64 || $dimensions[0]>8000 || $dimensions[1]>8000 || $dimensions['mime']!==$mime) self::fail('files','Image dimensions must be 64-8000 pixels.');
            $result[] = ['tmp'=>$tmp,'extension'=>$extensions[$mime]];
        }
        return $result;
    }

    public static function imageUrl(mixed $value, string $field): string
    {
        $url=self::text($value,$field,0,512);
        if ($url==='') return '';
        if (preg_match('~^/uploads/rooms/[a-f0-9]{32}\.(jpg|png|webp)$~D',$url)) return $url;
        if (!filter_var($url,FILTER_VALIDATE_URL) || !in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)) self::fail($field,'Invalid image URL.');
        return $url;
    }
}
