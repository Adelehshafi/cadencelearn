<?php

namespace App\Contracts;

interface LanguageModel
{
    /** @return array<string, mixed>|null null when the provider failed or did not answer with JSON */
    public function json(string $instructions, string $input): ?array;
}
