<?php

namespace App\Support\Deals;

class SetNumberExtractor
{
    /**
     * First 5-digit word-boundary match in name, else description (brick-deals style).
     */
    public static function extract(?string $productName, ?string $description = ''): ?string
    {
        if ($productName !== null && $productName !== '' && preg_match('/\b\d{5}\b/', $productName, $matches)) {
            return $matches[0];
        }

        if ($description !== null && $description !== '' && preg_match('/\b\d{5}\b/', $description, $matches)) {
            return $matches[0];
        }

        return null;
    }
}
