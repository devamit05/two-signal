<?php

namespace App\Contracts;

use App\Exceptions\FirebaseIdTokenException;

interface VerifiesFirebaseIdTokens
{
    /**
     * @throws FirebaseIdTokenException
     */
    public function subject(string $jwt): string;
}
