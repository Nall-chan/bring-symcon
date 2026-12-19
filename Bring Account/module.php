<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace BringAccount {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace BringAccount {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/VariableHelper.php') . '}');
eval('declare(strict_types=1);namespace BringAccount {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace BringAccount {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');
require_once dirname(__DIR__) . '/libs/BringAPI.php';
require_once dirname(__DIR__) . '/libs/Constants.php';
require_once dirname(__DIR__) . '/libs/DebugMask.php';
require_once dirname(__DIR__) . '/libs/TokenLogic.php';
require_once dirname(__DIR__) . '/libs/HttpHeader.php';
require_once dirname(__DIR__) . '/libs/HttpPayload.php';

/**
 * BringAccount
 *
 * @project       Bring
 * @file          module.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @property int $RefreshFailures Anzahl aufeinanderfolgender Fehlversuche bei Login/Token-Refresh
 * @property int $BlockedUntil Zeitpunkt (Unix-Zeit), bis zu dem nach HTTP 429 keine Anfrage an Bring geht
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class BringAccount extends IPSModuleStrict
{
    use \BringAccount\DebugHelper;
    use \BringAccount\VariableHelper;
    use \BringAccount\BufferHelper;
    use \BringAccount\Semaphore;

    /**
     * Status: Bring ist nicht erreichbar (mehrere Versuche in Folge fehlgeschlagen).
     */
    private const StatusConnectionError = IS_EBASE + 2;
    /**
     * Pause in Sekunden nach HTTP 429 (Too Many Requests), wenn Bring keine Wartezeit (Retry-After) nennt.
     */
    private const RateLimitPause = 5;
    /**
     * Längste Pause in Sekunden, die von Bring (Retry-After) übernommen wird.
     */
    private const RateLimitMaxPause = 900;
    /**
     * Fehlertext der letzten Anfrage von DoRequest (leer bei Erfolg).
     * DoRequest gibt selbst nichts aus, der Aufrufer entscheidet, ob der Fehler gemeldet wird.
     */
    private string $LastError = '';

    /**
     * HTTP-Status der letzten Anfrage von DoRequest (0 = keine Antwort).
     */
    private int $LastHttpCode = 0;

    private static $http_error =
        [
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            408 => 'Request Timeout',
            429 => 'Too Many Requests',
            500 => 'Server error',
            502 => 'Bad Gateway',
            503 => 'Service Unavailable',
            504 => 'Gateway Timeout'
        ];

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->RegisterAttributeString(\Bring\Attribute::Name, '');
        $this->RegisterAttributeString(\Bring\Attribute::EMail, '');
        $this->RegisterAttributeString(\Bring\Attribute::Password, '');
        $this->RegisterAttributeString(\Bring\Attribute::Uuid, '');
        $this->RegisterAttributeString(\Bring\Attribute::PublicUuid, '');
        $this->RegisterAttributeString(\Bring\Attribute::AccessToken, '');
        $this->RegisterAttributeInteger(\Bring\Attribute::AccessTokenExpiresIn, 0);
        $this->RegisterAttributeString(\Bring\Attribute::RefreshToken, '');
        $this->RegisterAttributeString(\Bring\Attribute::UserImage, '');
        $this->RegisterTimer(\Bring\Timer::RefreshToken, 0, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \Bring\Timer::RefreshToken . '",true);');
        $this->RefreshFailures = 0;
        // Nur hier und nicht in ApplyChanges: Die Pause nach HTTP 429 soll ein Übernehmen der Konfiguration
        // (auch das Wiederverbinden durch Symcon) überdauern. Ein abgelaufener Zeitpunkt hat keine Wirkung.
        $this->BlockedUntil = 0;
    }

    /**
     * Destroy
     *
     * @return void
     */
    public function Destroy(): void
    {
        //Never delete this line!
        parent::Destroy();
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();
        $this->RefreshFailures = 0;
        $this->UpdateSummary();
        if ($this->ReadAttributeInteger(\Bring\Attribute::AccessTokenExpiresIn)) {
            $this->RefreshToken();
        } elseif ($this->ReadAttributeString(\Bring\Attribute::EMail) && $this->ReadAttributeString(\Bring\Attribute::Password)) {
            // Keine Tokens, aber gespeicherte Zugangsdaten: anmelden
            $Error = $this->Relogin();
            if ($Error !== '') {
                echo $Error . PHP_EOL;
            }
        } else {
            $this->SetStatus(IS_INACTIVE);
        }
    }

    /**
     * RequestAction
     *
     * @param  string $Ident
     * @param  mixed $Value
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case \Bring\Timer::RefreshToken:
                $this->RefreshToken();
                break;
            case 'LoginPopup':
                $this->UpdateFormField('LoginPopup', 'visible', true);
                break;
            case 'ClearLogin':
                // Abmelden: Sitzung, Zugangsdaten (E-Mail bleibt als Vorgabe) und Timer löschen
                $this->ClearSession();
                $this->WriteAttributeString(\Bring\Attribute::Uuid, '');
                $this->WriteAttributeString(\Bring\Attribute::PublicUuid, '');
                $this->WriteAttributeString(\Bring\Attribute::Name, '');
                $this->WriteAttributeString(\Bring\Attribute::UserImage, '');
                $this->WriteAttributeString(\Bring\Attribute::Password, '');
                $this->RefreshFailures = 0;
                $this->UpdateFormField('Name', 'caption', '');
                $this->UpdateFormField('UserImage', 'image', '');
                $this->UpdateFormField('ClearLogin', 'visible', false);
                $this->UpdateFormField('Username', 'value', $this->ReadAttributeString(\Bring\Attribute::EMail));
                $this->UpdateFormField('Login', 'visible', true);
                $this->UpdateFormField('LoginPopup', 'visible', true);
                $this->UpdateSummary();
                $this->SetStatus(IS_INACTIVE);
                break;
        }
    }

    /**
     * SendLogin
     *
     * @param  string $Username
     * @param  string $Password
     * @return string
     */
    public function SendLogin(string $Username, string $Password): string
    {
        $Error = $this->Login($Username, $Password);
        if ($Error === '') {
            $this->ReloadForm();
        }
        return $Error;
    }

    /**
     * GetConfigurationForm
     *
     * @return string
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        if ($this->GetStatus() == IS_CREATING) {
            return json_encode($Form);
        }
        if ($this->ReadAttributeString(\Bring\Attribute::Uuid)) {
            $Form['elements'][0] = [
                'type'    => 'Label',
                'name'    => 'Name',
                'caption' => $this->Translate('Logged in user: ') . $this->ReadAttributeString(\Bring\Attribute::Name),
            ];
            $Form['elements'][1] = [
                'type'   => 'Image',
                'name'   => 'UserImage',
                'width'  => '200px',
                'image'  => $this->ReadAttributeString(\Bring\Attribute::UserImage)
            ];
            $Form['actions'][0]['visible'] = true;
            $Form['actions'][1]['visible'] = false;
            $Form['actions'][2]['visible'] = false;
        } else {
            $Form['actions'][0]['visible'] = false;
            $Form['actions'][1]['visible'] = true;
            $Form['actions'][1]['popup']['items'][1]['value'] = $this->ReadAttributeString(\Bring\Attribute::EMail);
            // Das gespeicherte Passwort wird nie ins Formular zurückgeschrieben.
            $Form['actions'][2]['visible'] = true;
        }
        return json_encode($Form);
    }

    /**
     * ForwardData
     *
     * @param  string $JSONString
     * @return string
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $this->SendDebug(__FUNCTION__, $Data, 0);
        // Frage der Kinder nach dem angemeldeten Benutzer (für ihre Zusammenfassung): ohne Anfrage an Bring, in jedem Status
        if (($Data[\Bring\FlowToParent::Method] ?? '') === \Bring\FlowToParent::MethodGetUser) {
            return serialize($this->GetUser());
        }
        switch ($this->GetStatus()) {
            case IS_ACTIVE:
                break;
            case IS_INACTIVE:
                echo $this->Translate('Instance is inactive') . PHP_EOL;
                return serialize(false);
            default:
                echo $this->Translate('Instance is in error state') . PHP_EOL;
                return serialize(false);
        }

        $Data[\Bring\FlowToParent::Url] = str_replace('%%%UserUuid%%%', $this->ReadAttributeString(\Bring\Attribute::Uuid), $Data[\Bring\FlowToParent::Url]);
        foreach ($Data[\Bring\FlowToParent::Payload] as &$Value) {
            $Value = str_replace('%%%UserUuid%%%', $this->ReadAttributeString(\Bring\Attribute::Uuid), $Value);
            $Value = str_replace('%%%PublicUserUuid%%%', $this->ReadAttributeString(\Bring\Attribute::PublicUuid), $Value);
        }
        unset($Value);
        $UsedToken = $this->ReadAttributeString(\Bring\Attribute::AccessToken);
        $Result = $this->DoRequest(
            $Data[\Bring\FlowToParent::Method],
            '' . $Data[\Bring\FlowToParent::Url],
            $Data[\Bring\FlowToParent::Payload]
        );
        $Reported = false;
        if (($Result === false) && ($this->LastHttpCode == 401)) {
            // Token abgelaufen (z.B. nach längerer Pause): erneuern und die Anfrage einmal wiederholen
            $this->SendDebug(__FUNCTION__, 'Token rejected, refresh and retry', 0);
            if ($this->RefreshToken($UsedToken)) {
                $Result = $this->DoRequest(
                    $Data[\Bring\FlowToParent::Method],
                    '' . $Data[\Bring\FlowToParent::Url],
                    $Data[\Bring\FlowToParent::Payload]
                );
            } else {
                $Reported = true; // RefreshToken hat den Fehler bereits gemeldet
            }
        }
        if (($Result === false) && !$Reported) {
            echo $this->LastError . PHP_EOL;
        }
        return serialize($Result);
    }

    /**
     * Login
     *
     * Meldet am Server an und speichert Sitzung und Zugangsdaten.
     * Gibt im Fehlerfall den Fehlertext zurück, sonst einen leeren String. Es erfolgt keine Ausgabe.
     *
     * @param  string $Username
     * @param  string $Password
     * @return string
     */
    private function Login(string $Username, string $Password): string
    {
        $this->SendDebug(__FUNCTION__, '', 0);
        $Result = $this->DoRequest(
            \Bring\Api\RequestMethod::POST,
            'bringauth',
            [
                \Bring\Attribute::EMail    => $Username,
                \Bring\Attribute::Password => $Password
            ],
            true
        );
        if ($Result !== false && !\Bring\TokenLogic::IsValidLogin($Result)) {
            $this->SendDebug(__FUNCTION__, 'Unexpected login response', 0);
            $this->LastError = $this->Translate('Invalid response from server');
            $this->LastHttpCode = 0; // wie ein Verbindungsfehler behandeln: später erneut versuchen
            $Result = false;
        }
        if ($Result === false) {
            if (\Bring\TokenLogic::IsTransientError($this->LastHttpCode)) {
                $this->ScheduleRetry();
            } else {
                $this->ClearTokenAttributes();
            }
            return $this->LastError ?: $this->Translate('Unauthorized');
        }
        $this->RefreshFailures = 0;
        $this->WriteAttributeString(\Bring\Attribute::EMail, $Username);
        $this->WriteAttributeString(\Bring\Attribute::Password, $Password);
        $this->WriteAttributeString(\Bring\Attribute::Name, $Result[\Bring\Attribute::Name]);
        $this->WriteAttributeString(\Bring\Attribute::Uuid, $Result[\Bring\Attribute::Uuid]);
        $this->WriteAttributeString(\Bring\Attribute::PublicUuid, $Result[\Bring\Attribute::PublicUuid]);
        $this->UpdateTokenData($Result);
        $this->UpdateSummary();
        $this->LoadProfile($Result[\Bring\Attribute::Uuid], $Result[\Bring\Attribute::PublicUuid]);
        return '';
    }

    /**
     * GetUser
     *
     * @return string E-Mail-Adresse des angemeldeten Benutzers, leer wenn niemand angemeldet ist
     */
    private function GetUser(): string
    {
        if ($this->ReadAttributeString(\Bring\Attribute::Uuid) === '') {
            return '';
        }
        return $this->ReadAttributeString(\Bring\Attribute::EMail);
    }

    /**
     * UpdateSummary
     *
     * Zeigt den angemeldeten Benutzer als Zusammenfassung im Objektbaum (nur Anzeige, keine Datenquelle).
     *
     * @return void
     */
    private function UpdateSummary(): void
    {
        $this->SetSummary($this->GetUser());
    }

    /**
     * Relogin
     *
     * Meldet mit den gespeicherten Zugangsdaten neu an.
     * Gibt im Fehlerfall den Fehlertext zurück, sonst einen leeren String.
     *
     * @return string
     */
    private function Relogin(): string
    {
        $Username = $this->ReadAttributeString(\Bring\Attribute::EMail);
        $Password = $this->ReadAttributeString(\Bring\Attribute::Password);
        if ($Username === '' || $Password === '') {
            $this->ClearTokenAttributes();
            return $this->Translate('Login error');
        }
        return $this->Login($Username, $Password);
    }

    /**
     * RefreshToken
     *
     * Erneuert die Tokens. Bei ungültigen Tokens wird mit den gespeicherten Zugangsdaten neu angemeldet,
     * bei vorübergehenden Fehlern bleiben die Tokens erhalten und es wird später erneut versucht.
     * Fehler werden per echo gemeldet. Parallele Aufrufe werden über eine Semaphore nacheinander ausgeführt.
     *
     * @param  string $RejectedToken Token, das der Server abgelehnt hat. Hat ein paralleler Aufruf das Token inzwischen
     *                               erneuert, wird nicht noch einmal erneuert.
     * @return bool true, wenn danach eine gültige Sitzung besteht
     */
    private function RefreshToken(string $RejectedToken = ''): bool
    {
        // Eine Anfrage dauert bis zu 5 s, daher länger als der Standard der Semaphore warten.
        $Locked = false;
        for ($i = 0; ($i < 20) && !$Locked; $i++) {
            $Locked = $this->lock('Token');
        }
        if (!$Locked) {
            echo $this->Translate('Token refresh is already in progress') . PHP_EOL;
            return false;
        }
        try {
            return $this->DoRefreshToken($RejectedToken);
        } finally {
            $this->unlock('Token');
        }
    }

    /**
     * DoRefreshToken
     *
     * @param  string $RejectedToken
     * @return bool
     */
    private function DoRefreshToken(string $RejectedToken): bool
    {
        $CurrentToken = $this->ReadAttributeString(\Bring\Attribute::AccessToken);
        if (($RejectedToken !== '') && ($CurrentToken !== '') && ($CurrentToken !== $RejectedToken)) {
            $this->SendDebug(__FUNCTION__, 'Token was already renewed by another call', 0);
            return true;
        }
        $this->SetTimerInterval(\Bring\Timer::RefreshToken, 0);
        $this->SendDebug(__FUNCTION__, '', 0);
        if ($CurrentToken === '') {
            return $this->ReportLoginError($this->Relogin());
        }
        $Result = $this->DoRequest(
            \Bring\Api\RequestMethod::POST,
            'bringauth/token',
            [
                \Bring\Attribute::AccessToken     => $this->ReadAttributeString(\Bring\Attribute::AccessToken),
                \Bring\Attribute::RefreshToken    => $this->ReadAttributeString(\Bring\Attribute::RefreshToken)
            ]
        );
        if ($Result !== false && !\Bring\TokenLogic::IsValidToken($Result)) {
            $this->SendDebug(__FUNCTION__, 'Unexpected token response', 0);
            $this->LastError = $this->Translate('Invalid response from server');
            $this->LastHttpCode = 0; // wie ein Verbindungsfehler behandeln: später erneut versuchen
            $Result = false;
        }
        if ($Result === false) {
            if (\Bring\TokenLogic::IsAuthError($this->LastHttpCode)) {
                // Tokens ungültig: mit den gespeicherten Zugangsdaten neu anmelden
                return $this->ReportLoginError($this->Relogin());
            }
            $this->ScheduleRetry();
            echo $this->LastError . PHP_EOL;
            return false;
        }
        $this->RefreshFailures = 0;
        $this->UpdateTokenData($Result);
        $this->UpdateFormField('ClearLogin', 'visible', true);
        $this->UpdateFormField('Login', 'visible', false);
        return true;
    }

    /**
     * ReportLoginError
     *
     * Meldet einen Fehler von Login/Relogin per echo.
     *
     * @param  string $Error Fehlertext oder leer bei Erfolg
     * @return bool true, wenn kein Fehler vorlag
     */
    private function ReportLoginError(string $Error): bool
    {
        if ($Error === '') {
            return true;
        }
        echo $Error . PHP_EOL;
        return false;
    }

    /**
     * ScheduleRetry
     *
     * Merkt einen vorübergehenden Fehler, plant einen neuen Versuch und setzt nach mehreren Fehlversuchen in Folge den Fehlerstatus.
     *
     * @return void
     */
    private function ScheduleRetry(): void
    {
        $this->RefreshFailures = $this->RefreshFailures + 1;
        $this->SendDebug(__FUNCTION__, $this->RefreshFailures, 0);
        $this->SetTimerInterval(\Bring\Timer::RefreshToken, \Bring\TokenLogic::RetryInterval);
        if ($this->RefreshFailures >= \Bring\TokenLogic::MaxFailures) {
            $this->SetStatus(self::StatusConnectionError);
        }
    }

    /**
     * LoadProfile
     *
     * @param  mixed $publicUuid
     * @return void
     */
    private function LoadProfile(string $Uuid, string $publicUuid): void
    {
        $Result = $this->DoRequest(
            \Bring\Api\RequestMethod::GET,
            'bringusers/profilepictures/' . $publicUuid
        );
        $this->SendDebug(__FUNCTION__, \Bring\DebugMask::Image($Result), 0);

        if ($Result) {
            $this->WriteAttributeString(\Bring\Attribute::UserImage, $Result);
            $this->UpdateFormField('UserImage', 'image', $Result);
        }
    }

    /**
     * Sendet eine Anfrage an den Bring Server und wertet die Antwort aus.
     * Es erfolgt keine Ausgabe, der Fehlertext steht danach in $LastError, der HTTP-Status in $LastHttpCode.
     *
     * @param string $RequestMethod GET, POST oder PUT
     * @param string $RequestURL    URL relativ zu Bring\Api::BringRestURL
     * @param array  $Payload       Parameter der Anfrage (bei POST/PUT als Formulardaten oder als ein JSON-String in Index 0)
     * @param bool   $IsLogin       true beim Login (ohne Tokens und Benutzer-UUID im Header)
     * @return array|string|bool    Dekodierte JSON-Antwort, Data-URI bei Bildern, true bei leerer Antwort auf POST/PUT, false bei Fehlern
     */
    private function DoRequest(string $RequestMethod = \Bring\Api\RequestMethod::GET, string $RequestURL = '', array $Payload = [], bool $IsLogin = false): array|string|bool
    {
        // Pause nach HTTP 429: Bis zum Ablauf geht keine Anfrage an Bring
        $Wait = $this->BlockedUntil - time();
        if ($Wait > 0) {
            $this->SendDebug('Too Many Requests', 'Request skipped, ' . $Wait . ' s left', 0);
            $this->LastHttpCode = 429;
            $this->LastError = sprintf($this->Translate('Too many requests, next attempt in %d seconds'), $Wait);
            return false;
        }
        $Parameter = '';
        $ContentType = '';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $RequestMethod);
        switch ($RequestMethod) {
            case \Bring\Api\RequestMethod::GET:
                if (count($Payload)) {
                    $Parameter = http_build_query($Payload);
                }
                curl_setopt($ch, CURLOPT_URL, \Bring\Api::BringRestURL . $RequestURL . ($Parameter ? '?' . $Parameter : ''));
                break;
            case \Bring\Api\RequestMethod::POST:
                curl_setopt($ch, CURLOPT_POST, true);
                // No break. Add additional comment above this line if intentional
            case \Bring\Api\RequestMethod::PUT:
                curl_setopt($ch, CURLOPT_URL, \Bring\Api::BringRestURL . $RequestURL);
                $Parameter = \Bring\HttpPayload::Build($Payload, $ContentType);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $Parameter);
                break;
        }
        $RequestHeader = $this->BuildHeader($IsLogin, $ContentType);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLINFO_HEADER_OUT, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 3000);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, 5000);
        /** @var array $_IPS */
        $this->SendDebug('RequestMethod:' . $_IPS['THREAD'], $RequestMethod, 0);
        $this->SendDebug('RequestURL:' . $_IPS['THREAD'], $RequestURL, 0);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $RequestHeader);
        // Zugangsdaten (Passwort, Tokens, Cookies) nie im Klartext ins Debug.
        $this->SendDebug('RequestHeader:' . $_IPS['THREAD'], \Bring\DebugMask::HeaderLines($RequestHeader), 0);
        $this->SendDebug('RequestData:' . $_IPS['THREAD'], \Bring\DebugMask::Data($Payload), 0);
        $response = curl_exec($ch);

        $HttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($HttpCode != 0) {
            $this->SendDebug('Request Headers:' . $_IPS['THREAD'], \Bring\DebugMask::HeaderBlock((string) curl_getinfo($ch, CURLINFO_HEADER_OUT)), 0);
        }
        $curl_errno = curl_errno($ch);
        $Header = '';
        $Result = '';
        if (!is_bool($response)) {
            $Parts = explode("\r\n\r\n", $response);
            $Header = array_shift($Parts);
            $Result = implode("\r\n\r\n", $Parts);
            if (is_null($Result)) {
                $Result = '';
            }
        }
        $ResponseHeader = \Bring\HttpHeader::Parse($Header);
        $MimeType = \Bring\HttpHeader::MimeType($ResponseHeader);
        $this->SendDebug('Result Headers:' . $_IPS['THREAD'], \Bring\DebugMask::HeaderBlock($Header), 0);
        $this->SendDebug('Result Body:' . $_IPS['THREAD'], \Bring\DebugMask::Body((string) $Result, $MimeType), 0);

        $this->LastError = '';
        $this->LastHttpCode = $HttpCode;
        switch ($HttpCode) {
            case 0:
                $ErrorText = curl_strerror($curl_errno);
                $this->SendDebug('CURL ERROR', $ErrorText, 0);
                $this->LastError = $this->Translate('Connection error') . ': ' . $ErrorText;
                $Result = false;
                break;
            case 202:
            case 204:
                if ($RequestMethod == \Bring\Api\RequestMethod::PUT) {
                    $Result = true;
                }
                break;
            default:
                if ($HttpCode >= 400) {
                    $ErrorText = self::$http_error[$HttpCode] ?? 'HTTP error';
                    $this->SendDebug($ErrorText, $HttpCode, 0);
                    $this->LastError = $this->Translate($ErrorText) . ' (' . $HttpCode . ')';
                    if ($HttpCode == 429) {
                        // Bring drosselt: Wartezeit von Bring übernehmen, sonst die eigene Pause
                        $Pause = \Bring\HttpHeader::RetryAfter($ResponseHeader, self::RateLimitPause, self::RateLimitMaxPause, time());
                        $this->BlockedUntil = time() + $Pause;
                        $this->SendDebug('Too Many Requests', 'Pause ' . $Pause . ' s', 0);
                    }
                    $Result = false;
                    break;
                }
                if (($RequestMethod != \Bring\Api\RequestMethod::GET) && ($Result == '')) {
                    $Result = true;
                } else {
                    switch ($MimeType) {
                        case 'image/jpeg':
                        case 'image/jpg':
                        case 'image/png':
                            $Result = 'data:' . ($MimeType == 'image/jpg' ? 'image/jpeg' : $MimeType) . ';base64,' . base64_encode($Result);
                            break;
                        default:
                            $Result = json_decode($Result, true);
                            if ($Result === null) {
                                $this->SendDebug('JSON ERROR', json_last_error_msg(), 0);
                                $this->LastError = $this->Translate('Invalid response from server');
                                $Result = false;
                            }
                            break;
                    }
                }
                break;
        }
        $this->SendDebug('Result:' . $_IPS['THREAD'], is_array($Result) ? \Bring\DebugMask::Data($Result) : \Bring\DebugMask::Image($Result), 0);
        return $Result;
    }

    /**
     * BuildHeader
     *
     * @param  bool $isLogin
     * @param  string $ContentType
     * @return array
     */
    private function BuildHeader(bool $isLogin, string $ContentType): array
    {
        $Header = \Bring\Api::GetApiHeader();
        if ($ContentType) {
            $Header[] = 'Content-Type: ' . $ContentType;
        }
        if (!$isLogin) {
            $Header[] = 'X-BRING-USER-UUID: ' . $this->ReadAttributeString(\Bring\Attribute::Uuid);
            $Header[] = 'Authorization: Bearer ' . $this->ReadAttributeString(\Bring\Attribute::AccessToken);
            $Header[] = 'Cookie: refresh_token=' . $this->ReadAttributeString(\Bring\Attribute::RefreshToken);
        }
        return $Header;
    }

    /**
     * ClearTokenAttributes
     *
     * @return void
     */
    private function ClearTokenAttributes(): void
    {
        $this->ClearSession();
        $this->SetStatus(IS_EBASE + 1);
    }

    /**
     * ClearSession
     *
     * Löscht Tokens und stoppt den Refresh-Timer.
     *
     * @return void
     */
    private function ClearSession(): void
    {
        $this->SetTimerInterval(\Bring\Timer::RefreshToken, 0);
        $this->WriteAttributeString(\Bring\Attribute::AccessToken, '');
        $this->WriteAttributeString(\Bring\Attribute::RefreshToken, '');
        $this->WriteAttributeInteger(\Bring\Attribute::AccessTokenExpiresIn, 0);
    }

    /**
     * UpdateTokenData
     *
     * @param  array $TokenData
     * @return void
     */
    private function UpdateTokenData(array $TokenData): void
    {
        $this->WriteAttributeString(\Bring\Attribute::AccessToken, $TokenData[\Bring\Attribute::AccessToken]);
        $this->WriteAttributeString(\Bring\Attribute::RefreshToken, $TokenData[\Bring\Attribute::RefreshToken]);
        $Timestamp = time() + $TokenData[\Bring\Attribute::AccessTokenExpiresIn];
        $this->WriteAttributeInteger(\Bring\Attribute::AccessTokenExpiresIn, $Timestamp);
        $Interval = \Bring\TokenLogic::RefreshInterval($TokenData[\Bring\Attribute::AccessTokenExpiresIn]);
        $this->SetTimerInterval(\Bring\Timer::RefreshToken, $Interval);
        $this->SendDebug('TokenExpire', $Timestamp, 0);
        $this->SendDebug('Set Token Refresh Interval', $Interval, 0);
        $this->SetStatus(IS_ACTIVE);
    }
}
