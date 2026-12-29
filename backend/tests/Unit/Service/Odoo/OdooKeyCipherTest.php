<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Odoo;

use App\Exception\Odoo\OdooConfigurationException;
use App\Exception\Odoo\OdooKeyDecryptionException;
use App\Service\Odoo\OdooKeyCipher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OdooKeyCipherTest extends TestCase
{
    public function testDecryptsForTheSameUser(): void
    {
        $cipher = $this->createCipher('a');
        $encrypted = $cipher->encrypt('odoo-key', 7);

        self::assertSame('odoo-key', $cipher->decrypt($encrypted, 7));
        self::assertNotSame($encrypted, $cipher->encrypt('odoo-key', 7));
    }

    public function testRejectsKeyOfAnotherUser(): void
    {
        $cipher = $this->createCipher('a');

        $this->expectException(OdooKeyDecryptionException::class);

        $cipher->decrypt($cipher->encrypt('odoo-key', 7), 8);
    }

    public function testRejectsKeyAfterChangeOfEncryptionKey(): void
    {
        $encrypted = $this->createCipher('a')->encrypt('odoo-key', 7);

        $this->expectException(OdooKeyDecryptionException::class);

        $this->createCipher('b')->decrypt($encrypted, 7);
    }

    public function testRejectsTruncatedValue(): void
    {
        $this->expectException(OdooKeyDecryptionException::class);

        $this->createCipher('a')->decrypt('dG9vIHNob3J0', 7);
    }

    #[DataProvider('provideInvalidEncryptionKeys')]
    public function testRequiresEncryptionKeyOf32Bytes(string $encodedKey): void
    {
        $this->expectException(OdooConfigurationException::class);

        new OdooKeyCipher($encodedKey)->encrypt('odoo-key', 7);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidEncryptionKeys(): iterable
    {
        yield 'missing' => [''];
        yield 'too short' => [base64_encode('short')];
        yield 'no Base64' => ['***'];
    }

    private function createCipher(string $character): OdooKeyCipher
    {
        return new OdooKeyCipher(base64_encode(str_repeat($character, 32)));
    }
}
