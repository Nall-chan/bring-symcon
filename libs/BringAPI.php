<?php

declare(strict_types=1);

/**
 * Bring REST API Client
 *
 * @project       Bring
 * @file          BringAPI.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */

namespace Bring{
    class Api
    {
        public const BringRestURL = 'https://api.getbring.com/rest/v2/';
        public const BringImagesURL = 'https://web.getbring.com/assets/images/';
        public const BringLocalesURL = 'https://web.getbring.com/locale/articles.%s.json';
        public const Login = 'Login';
        /**
         * Prüft das Format einer UUID (Liste, Benutzer).
         *
         * @param  string $Uuid
         * @return bool
         */
        public static function IsValidUuid(string $Uuid): bool
        {
            return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $Uuid) === 1;
        }

        /**
         * GetLists
         *
         * @return string
         */
        public static function GetLists(): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::GET,
                \Bring\FlowToParent::Url        => 'bringusers/%%%UserUuid%%%/lists',
                \Bring\FlowToParent::Payload    => []
            ]);
        }

        /**
         * GetUserSettings
         *
         * @return string
         */
        public static function GetUserSettings(): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::GET,
                \Bring\FlowToParent::Url        => 'bringusersettings/%%%UserUuid%%%',
                \Bring\FlowToParent::Payload    => []
            ]);
        }

        /**
         * LoadList
         *
         * @param  string $ListUuid
         * @return string
         */
        public static function GetList(string $ListUuid): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::GET,
                \Bring\FlowToParent::Url        => self::ListUrl($ListUuid),
                \Bring\FlowToParent::Payload    => []
            ]);
        }

        /**
         * GetListDetail
         *
         * @param  string $ListUuid
         * @return string
         */
        public static function GetListDetail(string $ListUuid): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::GET,
                \Bring\FlowToParent::Url        => self::ListUrl($ListUuid, '/details'),
                \Bring\FlowToParent::Payload    => []
            ]);
        }

        /**
         * GetUser
         *
         * Fragt die Konto-Instanz nach dem angemeldeten Benutzer (ohne Anfrage an Bring).
         * Die Antwort ist die serialisierte E-Mail-Adresse oder ein leerer String, wenn niemand angemeldet ist.
         *
         * @return string
         */
        public static function GetUser(): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\FlowToParent::MethodGetUser,
                \Bring\FlowToParent::Url        => '',
                \Bring\FlowToParent::Payload    => []
            ]);
        }

        /**
         * SendNotification
         *
         * @param  string $ListUuid
         * @param  string $NotificationType
         * @param  string $ItemName
         * @return string
         */
        public static function SendNotification(string $ListUuid, string $NotificationType, string $ItemName = ''): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::POST,
                \Bring\FlowToParent::Url        => 'bringnotifications/lists/' . rawurlencode($ListUuid),
                \Bring\FlowToParent::Payload    => [
                    json_encode([
                        'arguments'                     => [$ItemName],
                        'listNotificationType'          => $NotificationType,
                        'senderPublicUserUuid'          => '%%%PublicUserUuid%%%'])
                ]
            ]);
        }

        /**
         * AddItem
         *
         * @param  string $ListUuid
         * @param  string $ItemName
         * @param  string $Specification
         * @return string
         */
        public static function AddItem(string $ListUuid, string $ItemName, string $Specification): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::PUT,
                \Bring\FlowToParent::Url        => self::ListUrl($ListUuid),
                \Bring\FlowToParent::Payload    => [
                    'purchase'     => $ItemName,
                    'recently'     => '',
                    'specification'=> $Specification,
                    'remove'       => '',
                    'sender'       => '%%%PublicUserUuid%%%'
                ]
            ]);
        }

        /**
         * ChangeMultipleItems
         *
         * @param  string $ListUuid
         * @param  array $Items
         * @return string
         */
        public static function ChangeMultipleItems(string $ListUuid, array $Items): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::PUT,
                \Bring\FlowToParent::Url        => self::ListUrl($ListUuid, '/items'),
                \Bring\FlowToParent::Payload    => [
                    json_encode([
                        /*
                    "accuracy": "0.0",
                    "altitude" => "0.0",
                    "latitude"=> "0.0",
                    "longitude"=> "0.0",
                         */
                        'changes'      => $Items,
                        'sender'       => '%%%PublicUserUuid%%%'
                    ])
                ]
            ]);
        }

        /**
         * AddToRecentlyItem
         *
         * @param  string $ListUuid
         * @param  string $ItemName
         * @param  string $Specification
         * @return string
         */
        public static function AddToRecentlyItem(string $ListUuid, string $ItemName, string $Specification): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::PUT,
                \Bring\FlowToParent::Url        => self::ListUrl($ListUuid),
                \Bring\FlowToParent::Payload    => [
                    'purchase'     => '',
                    'recently'     => $ItemName,
                    'specification'=> $Specification,
                    'remove'       => '',
                    'sender'       => '%%%PublicUserUuid%%%'
                ]
            ]);
        }

        /**
         * RemoveItem
         *
         * Entfernt einen Artikel ganz aus der Liste (aus „Kaufen“ und „Zuletzt verwendet“).
         *
         * @param  string $ListUuid
         * @param  string $ItemName
         * @return string
         */
        public static function RemoveItem(string $ListUuid, string $ItemName): string
        {
            return json_encode([
                \Bring\FlowToParent::DataID     => \Bring\GUID::SendToIO,
                \Bring\FlowToParent::Method     => \Bring\Api\RequestMethod::PUT,
                \Bring\FlowToParent::Url        => self::ListUrl($ListUuid),
                \Bring\FlowToParent::Payload    => [
                    'purchase'     => '',
                    'recently'     => '',
                    'specification'=> '',
                    'remove'       => $ItemName,
                    'sender'       => '%%%PublicUserUuid%%%'
                ]
            ]);
        }

        /**
         * GetApiHeader
         *
         * @return array Header
         */
        public static function GetApiHeader(): array
        {
            return [
                'X-BRING-API-KEY: cof4Nc6D8saplXjE3h3HXqHH8m7VU2i1Gs0g85Sp',
                'X-BRING-CLIENT: webApp',
                'X-BRING-COUNTRY: de',
            ];
        }

        /**
         * GetWebHeader
         *
         * @return array  Header
         */
        public static function GetWebHeader(): array
        {
            return [
                'pragma: no-cache',
                'cache-control: no-cache',
                'sec-ch-ua-platform: "Windows"',
                'sec-ch-ua: "Chromium";v="130", "Google Chrome";v="130", "Not?A_Brand";v="99"',
                'sec-ch-ua-mobile: ?0',
                'accept: image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8',
                'sec-fetch-site: same-origin',
                'sec-fetch-mode: no-cors',
                'sec-fetch-dest: image',
                'referer: https://web.getbring.com/app/lists/0',
                'accept-language: de-DE,de;q=0.9,en-US;q=0.8,en;q=0.7',
                'cookie: bring-terms-notice=1;'
            ];
        }

        /**
         * Relative URL einer Liste. Die UUID wird kodiert, sie kann so nie den Pfad verlassen.
         *
         * @param  string $ListUuid
         * @param  string $Suffix z.B. '/details'
         * @return string
         */
        private static function ListUrl(string $ListUuid, string $Suffix = ''): string
        {
            return 'bringlists/' . rawurlencode($ListUuid) . $Suffix;
        }
    }

    /**
     * GUID
     */
    class GUID
    {
        public const Account = '{C6D2590B-D9DB-113F-5EF1-9323E7B9DBDA}';
        public const List = '{44D63530-0E14-8B8F-3E1A-A79728240524}';
        public const SendToIO = '{63EFC3AC-198A-DE2F-1770-F98D7E61A5D0}';
    }

    /**
     * Property
     */
    class Property
    {
        public const ListUuid = 'listUuid';
        public const RefreshInterval = 'RefreshInterval';
        public const EnableTextboxVariable = 'EnableTextboxVariable';
        public const EnableRefreshIntegerVariable = 'EnableRefreshIntegerVariable';
        public const EnableNotificationIntegerVariable = 'EnableNotificationIntegerVariable';
        public const EnableNotificationStringVariable = 'EnableNotificationStringVariable';
        public const AutomaticallySendNotification = 'AutomaticallySendNotification';

    }

    /**
     * Attribute
     */
    class Attribute
    {
        public const Uuid = 'uuid';
        public const Name = 'name';
        public const EMail = 'email';
        public const Password = 'password';
        public const PublicUuid = 'publicUuid';
        public const AccessToken = 'access_token';
        public const RefreshToken = 'refresh_token';
        /**
         * Schlüssel 'expires_in' der API (Gültigkeit in Sekunden). Als Attribut der Instanz steht darunter der Ablaufzeitpunkt (Unix-Zeit).
         */
        public const AccessTokenExpiresIn = 'expires_in';
        public const UserImage = 'UserImage';
        public const ListLocale = 'ListLocale';
        public const AllLists = 'AllLists';
    }

    /**
     * Timer
     */
    class Timer
    {
        public const RefreshToken = 'RefreshToken';
        public const RefreshList = 'RefreshList';
        public const SendListChangeNotification = 'SendListChangeNotification';
    }

    /**
     * Variable
     */
    class Variable
    {
        public const TextBox = 'TextBox';
        public const Reload = 'Reload';
        public const Notify = 'Notify';
        public const UrgentItem = 'UrgentItem';
    }

    /**
     * TileAction
     *
     * Aktionen, die die Kachel (libs/tile/tile.js, Bring List/tile.js) per requestAction auslöst.
     */
    class TileAction
    {
        public const Purchased = 'purchased';
        public const AddItem = 'addItem';
        public const EditSpecification = 'editSpecification';
        public const ReloadList = 'reloadList';
        /**
         * Artikel umbenennen (ersetzen) bzw. ganz aus der Liste entfernen.
         */
        public const RenameItem = 'renameItem';
        public const RemoveItem = 'removeItem';
        /**
         * Die Kachel fordert ihre Daten an (beim Start).
         */
        public const Reload = 'TileReload';
        /**
         * Die Kachel fordert fehlende Artikelbilder an.
         */
        public const Icons = 'TileIcons';
    }

    /**
     * VisualizationType
     *
     * Werte für SetVisualizationType. Die Kernel-Konstanten INSTANCE_VISUALIZATION_TYPE_* gibt es
     * nicht in jeder unterstützten Symcon-Version (vor 9.1 fehlen sie teilweise), daher eigene Werte.
     */
    class VisualizationType
    {
        public const None = 0;
        public const Html = 1;
        public const HtmlFullscreen = 2;
    }

    /**
     * FlowToParent
     */
    class FlowToParent
    {
        public const DataID = 'DataID';
        public const Url = 'Url';
        public const Method = 'Method';
        public const Payload = 'Payload';
        /**
         * Wert für Method: keine Anfrage an Bring, das Konto liefert den angemeldeten Benutzer (E-Mail-Adresse).
         */
        public const MethodGetUser = 'GetUser';
    }

}

namespace Bring\Api{

    /**
     * RequestMethod
     */
    class RequestMethod
    {
        public const GET = 'GET';
        public const POST = 'POST';
        public const PUT = 'PUT';
    }

    /**
     * NotificationTypes
     */
    class NotificationTypes
    {
        public const CHANGED_LIST = 'CHANGED_LIST';
        public const GOING_SHOPPING = 'GOING_SHOPPING';
        public const SHOPPING_DONE = 'SHOPPING_DONE';
        public const URGENT_MESSAGE = 'URGENT_MESSAGE';
    }
}

/**
 * Weitere Endpunkte der Bring Web-App (aus dem Mitschnitt von web.getbring.com), derzeit nicht umgesetzt:
 *
 * - Artikel suchen: 'bringlistitemdetails/?listUuid=<ListUuid>&itemId=<Artikel>'
 * - Ausgeblendete Icons: 'bringproducts'
 * - Funktionen des Benutzers: 'bringusers/<UserUuid>/features'
 * - Benutzer einer Liste: 'bringlists/<ListUuid>/users'
 */
