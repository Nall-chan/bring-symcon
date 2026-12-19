<?php

declare(strict_types=1);

/**
 * Aktionen der Kachel von Bring List
 *
 * @project       Bring
 * @file          TileAction.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */

namespace Bring;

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
