<?php

namespace App\Support;

use App\Models\AppUser;
use Illuminate\Validation\ValidationException;

class EmailRecipients
{
    /**
     * @param  array<string, mixed>  $audience
     * @return list<string>
     */
    public static function addresses(array $audience): array
    {
        if (! empty($audience['is_onesignal_segments'])) {
            throw ValidationException::withMessages([
                'segment_keys' => 'Resend needs email addresses. Use Twosignal filters or send to an individual.',
            ]);
        }

        $direct = array_values(array_unique(array_filter(
            $audience['emails'] ?? [],
            fn ($email) => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)
        )));

        if ($direct !== []) {
            return $direct;
        }

        return MessagePersonalizer::recipients($audience)
            ->map(fn (AppUser $user) => trim((string) ($user->tags['bs_email'] ?? '')))
            ->filter(fn (string $email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }
}
