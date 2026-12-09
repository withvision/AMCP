<?php
declare(strict_types=1);
namespace AudistoMcp\Auth;

use AudistoMcp\Core\{Db, Request, Util};

final class Authenticator
{
    public static function principal(Request $req): ?Principal
    {
        $t = $req->bearer();
        if (!$t) return null;
        if (str_starts_with($t, OAuthService::AT_PREFIX)) return OAuthService::lookupAccessToken($t);
        if (str_starts_with($t, TokenService::PREFIX)) return TokenService::lookup($t);
        return null;
    }
}
