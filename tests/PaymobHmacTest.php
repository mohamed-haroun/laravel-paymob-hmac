<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Tests;

use MohamedHaroun\PaymobHmac\PaymobHmac;
use PHPUnit\Framework\TestCase;

final class PaymobHmacTest extends TestCase
{
    // Sample transaction from the Paymob docs.
    private const OBJ = [
        'amount_cents' => 100,
        'created_at' => '2020-03-25T18:39:44.719228',
        'currency' => 'EGP',
        'error_occured' => false,
        'has_parent_transaction' => false,
        'id' => 2556706,
        'integration_id' => 6741,
        'is_3d_secure' => true,
        'is_auth' => false,
        'is_capture' => false,
        'is_refunded' => false,
        'is_standalone_payment' => true,
        'is_voided' => false,
        'order' => ['id' => 4778239],
        'owner' => 4705,
        'pending' => false,
        'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
        'success' => true,
    ];

    private const EXPECTED_STRING = '1002020-03-25T18:39:44.719228EGPfalsefalse25567066741truefalsefalsefalsetruefalse47782394705false2346MasterCardcardtrue';

    // HMAC-SHA512 of EXPECTED_STRING with the secret "test-secret".
    private const EXPECTED_HMAC = '4f58b70d04ded9bfadede536d18348e3d68053c3c8e3a0be42e9189798bdfdd65173856e99902d78dd777d5e12d306f80351a4f0263d431f8d258ce6ee6eee56';

    public function test_it_builds_the_documented_string(): void
    {
        $this->assertSame(self::EXPECTED_STRING, (new PaymobHmac('test-secret'))->concatenate(self::OBJ));
    }

    public function test_it_signs_and_verifies(): void
    {
        $v = new PaymobHmac('test-secret');

        $this->assertSame(self::EXPECTED_HMAC, $v->sign(self::OBJ));
        $this->assertTrue($v->verify(self::OBJ, self::EXPECTED_HMAC));
        $this->assertTrue($v->verify(self::OBJ, strtoupper(self::EXPECTED_HMAC)));
    }

    public function test_it_rejects_tampered_data(): void
    {
        $obj = self::OBJ;
        $obj['amount_cents'] = 1;

        $this->assertFalse((new PaymobHmac('test-secret'))->verify($obj, self::EXPECTED_HMAC));
    }

    public function test_it_rejects_wrong_secret_and_missing_signature(): void
    {
        $this->assertFalse((new PaymobHmac('other'))->verify(self::OBJ, self::EXPECTED_HMAC));
        $this->assertFalse((new PaymobHmac('test-secret'))->verify(self::OBJ, null));
        $this->assertFalse((new PaymobHmac('test-secret'))->verify(self::OBJ, ''));
        $this->assertFalse((new PaymobHmac(''))->verify(self::OBJ, self::EXPECTED_HMAC));
    }
}
