<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

final class AudistoException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly ?string $hint = null,
        public readonly ?string $path = null,
    ) {
        parent::__construct($message);
    }
}
