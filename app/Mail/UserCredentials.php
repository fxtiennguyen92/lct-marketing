<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Email gửi thông tin đăng nhập cho người dùng mới (hoặc gửi lại khi chưa đăng nhập lần nào). */
class UserCredentials extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $plainPassword,
        public bool $resent = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->resent ? 'Thông tin đăng nhập mới' : 'Tài khoản của bạn').' · '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.user-credentials',
            text: 'emails.user-credentials-text',
            with: ['loginUrl' => route('login')],
        );
    }
}
