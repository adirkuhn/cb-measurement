<?php

use CbMeasurement\UserData;
use PHPUnit\Framework\TestCase;

final class UserDataTest extends TestCase
{
    public function test_normalizes_email(): void
    {
        $this->assertSame('maria@example.com', UserData::normalizeEmail('  Maria@Example.COM '));
    }

    public function test_removes_dots_from_gmail_local_part(): void
    {
        $this->assertSame('joaosilva@gmail.com', UserData::normalizeEmail('Joao.Silva@gmail.com'));
        $this->assertSame('joaosilva@googlemail.com', UserData::normalizeEmail('joao.silva@googlemail.com'));
    }

    public function test_rejects_invalid_email(): void
    {
        $this->assertSame('', UserData::normalizeEmail('not-an-email'));
    }

    /** @dataProvider phones */
    public function test_normalizes_phone_to_e164(string $raw, string $expected): void
    {
        $this->assertSame($expected, UserData::normalizePhone($raw, '+31'));
    }

    public static function phones(): array
    {
        return [
            'national mobile' => ['06 1234 5678', '+31612345678'],
            'international plus' => ['+55 (11) 98765-4321', '+5511987654321'],
            'international 00' => ['0031612345678', '+31612345678'],
            'no trunk prefix' => ['612345678', '+31612345678'],
            'too short' => ['12345', ''],
            'empty' => ['', ''],
        ];
    }

    public function test_calling_code_without_plus(): void
    {
        $this->assertSame('+32470123456', UserData::normalizePhone('0470 12 34 56', '32'));
    }

    public function test_command_hashes_normalized_values(): void
    {
        $this->assertSame([
            'set',
            'user_data',
            [
                'sha256_email_address' => hash('sha256', 'maria@example.com'),
                'sha256_phone_number' => hash('sha256', '+31612345678'),
            ],
        ], UserData::command('Maria@Example.com', '06-12345678', '+31'));
    }

    public function test_command_skips_missing_values(): void
    {
        $this->assertSame(
            ['set', 'user_data', ['sha256_email_address' => hash('sha256', 'a@b.nl')]],
            UserData::command('a@b.nl', '', '+31')
        );
        $this->assertNull(UserData::command('', '', '+31'));
    }
}
