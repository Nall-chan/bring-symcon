<?php

declare(strict_types=1);

/**
 * Namen der Eigenschaften, Attribute, Timer und Statusvariablen der Module
 *
 * @project       Bring
 * @file          Constants.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */

namespace Bring;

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
