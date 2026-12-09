<?php
declare(strict_types=1);
namespace AudistoMcp\Auth;

final class Principal
{
    public function __construct(
        public int $userId,
        public string $kind,            // bearer | oauth
        public ?int $tokenId = null,
        public ?int $grantId = null,
        public ?string $outputFormat = null,
    ) {}
}
