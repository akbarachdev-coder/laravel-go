<?php

namespace Tests\Security;

use Tests\TestCase;
use App\Modules\Monitoring\Validators\UrlSecurityValidator;
use App\Shared\Exceptions\SsrfAttemptException;

/**
 * Security tests for SSRF and DNS Rebinding protection.
 *
 * Tests the URL Security Validator which blocks:
 * - Loopback addresses (127.0.0.0/8, ::1/128)
 * - Private networks (10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16)
 * - Link-local addresses (169.254.0.0/16, fe80::/10)
 * - Cloud metadata (169.254.169.254)
 * - Reserved addresses (0.0.0.0/8, 224.0.0.0/4 multicast)
 *
 * @see \App\Modules\Monitoring\Validators\UrlSecurityValidator
 */
class SsrfValidationTest extends TestCase
{
    /** @var \App\Modules\Monitoring\Validators\UrlSecurityValidator */
    protected $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new UrlSecurityValidator();
    }

    /**
     * Test that public DNS resolvers are allowed.
     *
     * @group ssrf
     */
    public function test_public_dns_allowed(): void
    {
        $this->assertTrue($this->validator->isValidUrl('http://8.8.8.8/'));
        $this->assertTrue($this->validator->isValidUrl('http://1.1.1.1/'));
        $this->assertTrue($this->validator->isValidUrl('https://google.com/'));
    }

    /**
     * Test that loopback addresses are blocked.
     *
     * @group ssrf
     */
    public function test_loopback_blocked(): void
    {
        $this->assertFalse($this->validator->isValidUrl('http://127.0.0.1/'));
        $this->assertFalse($this->validator->isValidUrl('http://localhost/'));
        $this->assertFalse($this->validator->isValidUrl('http://[::1]/'));
    }

    /**
     * Test that private IPv4 networks are blocked.
     *
     * @group ssrf
     */
    public function test_private_ipv4_blocked(): void
    {
        $this->assertFalse($this->validator->isValidUrl('http://10.0.0.1/'));
        $this->assertFalse($this->validator->isValidUrl('http://10.255.255.5/'));
        $this->assertFalse($this->validator->isValidUrl('http://172.16.0.1/'));
        $this->assertFalse($this->validator->isValidUrl('http://172.31.255.255/'));
        $this->assertFalse($this->validator->isValidUrl('http://192.168.0.1/'));
        $this->assertFalse($this->validator->isValidUrl('http://192.168.255.255/'));
    }

    /**
     * Test that link-local addresses are blocked.
     *
     * @group ssrf
     */
    public function test_link_local_blocked(): void
    {
        $this->assertFalse($this->validator->isValidUrl('http://169.254.169.254/'));
        $this->assertFalse($this->validator->isValidUrl('http://169.254.1.1/'));
    }

    /**
     * Test that cloud metadata endpoints are blocked.
     *
     * @group ssrf
     */
    public function test_cloud_metadata_blocked(): void
    {
        $this->assertFalse($this->validator->isValidUrl('http://169.254.169.254/latest/meta-data/'));
    }

    /**
     * Test that reserved/multicast addresses are blocked.
     *
     * @group ssrf
     */
    public function test_reserved_blocked(): void
    {
        $this->assertFalse($this->validator->isValidUrl('http://224.0.0.1/'));
        $this->assertFalse($this->validator->isValidUrl('http://239.255.255.253/'));
    }

    /**
     * Test that zero address is blocked.
     *
     * @group ssrf
     */
    public function test_zero_address_blocked(): void
    {
        $this->assertFalse($this->validator->isValidUrl('http://0.0.0.0/'));
    }

    /**
     * Test that the validator returns a meaningful error message.
     *
     * @group ssrf
     */
    public function test_validator_returns_error(): void
    {
        $this->assertFalse($this->validator->isValidUrl('http://127.0.0.1/'));
        $this->assertNotNull($this->validator->getLastError());
    }
}