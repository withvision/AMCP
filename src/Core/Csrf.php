<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('csrf');
        if (!$t) { $t = bin2hex(random_bytes(24)); Session::set('csrf', $t); }
        return $t;
    }
    public static function field(): string { return '<input type="hidden" name="_csrf" value="' . Util::e(self::token()) . '">'; }
    public static function check(Request $r): bool
    {
        $sent = $r->post('_csrf') ?? $r->header('x-csrf-token') ?? '';
        return is_string($sent) && hash_equals(self::token(), $sent);
    }
}
