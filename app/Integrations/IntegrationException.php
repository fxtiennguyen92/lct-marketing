<?php

namespace App\Integrations;

use RuntimeException;

class IntegrationException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $needsReauth = false, public readonly bool $permission = false)
    {
        parent::__construct($message);
    }

    public static function reauth(string $message = 'Phiên đăng nhập đã hết hạn hoặc bị thu hồi. Cần kết nối lại.'): self
    {
        return new self($message, needsReauth: true);
    }

    public static function permission(string $message): self
    {
        return new self($message, permission: true);
    }
}
