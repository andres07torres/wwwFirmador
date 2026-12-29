<?php

declare(strict_types=1);

namespace App\Tests\Service\Security;

use App\Service\Security\ExternalUrlValidator;
use PHPUnit\Framework\TestCase;

final class ExternalUrlValidatorTest extends TestCase
{
    public function testAllowsPublicHttpsUrl(): void
    {
        $validator = new ExternalUrlValidator();
        $validator->assertSafePublicUrl('https://8.8.8.8/test');
        $this->addToAssertionCount(1);
    }

    public function testRejectsLocalhostAndPrivateIps(): void
    {
        $validator = new ExternalUrlValidator();
        foreach (['http://localhost/admin', 'http://127.0.0.1:8010/health', 'http://169.254.169.254/latest/meta-data/', 'file:///etc/passwd'] as $url) {
            try {
                $validator->assertSafePublicUrl($url);
                self::fail(sprintf('Expected SSRF rejection for %s', $url));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
