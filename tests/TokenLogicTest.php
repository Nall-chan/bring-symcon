<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/BringAPI.php';
require_once __DIR__ . '/../libs/Constants.php';
require_once __DIR__ . '/../libs/TokenLogic.php';

class TokenLogicTest extends TestCase
{
    public static function intervals(): array
    {
        return [
            'normal (7 Tage)'      => [604799, (604799 - 300) * 1000],
            'eine Stunde'          => [3600, 3300000],
            'knapp über Grenze'    => [360, 60000],
            'kurz: halbe Laufzeit' => [300, 150000],
            'sehr kurz: Minimum'   => [20, 30000],
            'Null'                 => [0, 30000],
            'negativ'              => [-5, 30000],
            'riesig: Obergrenze'   => [PHP_INT_MAX >> 20, 2147483647],
        ];
    }

    #[DataProvider('intervals')]
    public function testRefreshInterval(int $ExpiresIn, int $Expected): void
    {
        $Interval = \Bring\TokenLogic::RefreshInterval($ExpiresIn);
        $this->assertSame($Expected, $Interval);
        $this->assertGreaterThan(0, $Interval);
    }

    public function testErrorClassification(): void
    {
        foreach ([400, 401, 403] as $Code) {
            $this->assertTrue(\Bring\TokenLogic::IsAuthError($Code));
            $this->assertFalse(\Bring\TokenLogic::IsTransientError($Code));
        }
        foreach ([0, 408, 429, 500, 502, 503, 504] as $Code) {
            $this->assertTrue(\Bring\TokenLogic::IsTransientError($Code), (string) $Code);
            $this->assertFalse(\Bring\TokenLogic::IsAuthError($Code));
        }
        foreach ([200, 404, 405] as $Code) {
            $this->assertFalse(\Bring\TokenLogic::IsAuthError($Code));
            $this->assertFalse(\Bring\TokenLogic::IsTransientError($Code));
        }
    }

    public function testValidLogin(): void
    {
        $Login = [
            'name'         => 'Max', 'uuid' => 'u', 'publicUuid' => 'p',
            'access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 604799, 'token_type' => 'Bearer'
        ];
        $this->assertTrue(\Bring\TokenLogic::IsValidLogin($Login));
        foreach (['name', 'uuid', 'publicUuid', 'access_token', 'refresh_token', 'expires_in'] as $Key) {
            $Broken = $Login;
            unset($Broken[$Key]);
            $this->assertFalse(\Bring\TokenLogic::IsValidLogin($Broken), $Key);
        }
        $this->assertFalse(\Bring\TokenLogic::IsValidLogin(null));
        $this->assertFalse(\Bring\TokenLogic::IsValidLogin(true));
        $this->assertFalse(\Bring\TokenLogic::IsValidLogin(''));
        $this->assertFalse(\Bring\TokenLogic::IsValidLogin(array_merge($Login, ['uuid' => ''])));
        $this->assertFalse(\Bring\TokenLogic::IsValidLogin(array_merge($Login, ['expires_in' => '3600'])));
    }

    public function testValidToken(): void
    {
        $this->assertTrue(\Bring\TokenLogic::IsValidToken(['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 10]));
        $this->assertFalse(\Bring\TokenLogic::IsValidToken(['access_token' => 'a', 'expires_in' => 10]));
        $this->assertFalse(\Bring\TokenLogic::IsValidToken(false));
    }
}
