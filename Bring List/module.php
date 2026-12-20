<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/AttributeArrayHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/VariableProfileHelper.php') . '}');
require_once dirname(__DIR__) . '/libs/BringAPI.php';
require_once dirname(__DIR__) . '/libs/Constants.php';
require_once dirname(__DIR__) . '/libs/TileAction.php';
require_once dirname(__DIR__) . '/libs/CachePath.php';
require_once dirname(__DIR__) . '/libs/ItemList.php';
require_once dirname(__DIR__) . '/libs/VariablePresentation.php';

/**
 * BringList
 *
 * @project       Bring
 * @file          module.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 *
 * @property int $ParentID
 * @property array $UserDefinedItems Eigene Artikel: itemId => userIconItemId
 * @property array $List
 * @property int $LastUpdate
 * @method void RegisterParent()
 * @method void RegisterAttributeArray(string $name, mixed $Value, int $Size = 0)
 * @method array ReadAttributeArray(string $name)
 * @method void WriteAttributeArray(string $name, mixed $value)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 * @method void UnregisterProfile(string $Name)
 * @method void RegisterProfileIntegerEx(string $Name, string $Icon, string $Prefix, string $Suffix, array $Associations, int $MaxValue = -1, float $StepSize = 0)
 * @method void RegisterProfileStringEx(string $Name, string $Icon, string $Prefix, string $Suffix, array $Associations)
 */
class BringList extends IPSModuleStrict
{
    use \BringList\DebugHelper;
    use \BringList\BufferHelper;
    use \BringList\AttributeArrayHelper;
    use \BringList\VariableProfileHelper;
    use \BringList\InstanceStatus {
        \BringList\InstanceStatus::MessageSink as IOMessageSink;
        \BringList\InstanceStatus::RequestAction as IORequestAction;
    }

    /**
     * Status: Es ist keine Liste ausgewählt.
     */
    private const StatusNoList = IS_EBASE + 1;

    /**
     * Status: Die Anfrage an Bring ist fehlgeschlagen (Liste konnte nicht geladen werden).
     */
    private const StatusRequestError = IS_EBASE + 2;

    /**
     * Maximales Alter des Artikelkatalogs in Sekunden (7 Tage), danach wird er neu geladen.
     */
    private const CatalogMaxAge = 604800;

    /**
     * Flags für JSON der Kachel (auch eingebettet in <script>: kein Text kann das Script-Tag verlassen).
     */
    private const TileJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * Höchstzahl der Artikelbilder, die die Kachel je Anfrage nachladen kann.
     */
    private const TileIconsPerRequest = 20;

    /**
     * Wert von VariableCustomAction, wenn der Nutzer die Aktion einer Variable deaktiviert hat
     * (Kernel-Konstante VARIABLE_ACTION_DISABLED, nicht in jeder unterstützten Version vorhanden).
     */
    private const VariableActionDisabled = 1;

    /**
     * Englische Texte der Kachel (Schlüssel für translate() der Kachel, Rückfall ohne Visu).
     */
    private const TileTexts = [
        'Entries', 'All', 'Cancel', 'OK', 'Item', 'Items', 'All purchased', 'No entries', 'Purchase', 'Last used',
        'What do you want to buy?', 'Search', 'Search or add', 'Add "%s"', 'Edit', 'Specification', 'Urgent', '%s done', 'Undo', 'Name', 'Remove', 'Remove "%s" from the list?',
        'Send notification to all list members?', 'Notification sent', 'Reload List', 'As of',
        'No list selected', 'Request to Bring failed', 'Not connected'
    ];

    /**
     * Katalog der Artikelnamen (Artikel-ID => Name), gilt nur für den laufenden Aufruf.
     */
    private ?array $CatalogCache = null;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->ParentID = 0;
        $this->UserDefinedItems = [];
        $this->LastUpdate = 0;
        $this->List = [
            'purchase'=> [],
            'recently'=> []
        ];
        $this->RegisterAttributeArray(\Bring\Attribute::AllLists, []);
        $this->RegisterAttributeString(\Bring\Attribute::ListLocale, '');
        $this->RegisterPropertyString(\Bring\Property::ListUuid, '');
        $this->RegisterPropertyInteger(\Bring\Property::RefreshInterval, 0);
        $this->RegisterPropertyInteger(\Bring\Property::AutomaticallySendNotification, 0);
        $this->RegisterPropertyBoolean(\Bring\Property::EnableNotificationIntegerVariable, true);
        $this->RegisterPropertyBoolean(\Bring\Property::EnableNotificationStringVariable, true);
        $this->RegisterPropertyBoolean(\Bring\Property::EnableRefreshIntegerVariable, true);
        $this->RegisterPropertyBoolean(\Bring\Property::EnableTextboxVariable, true);

        $this->RegisterTimer(\Bring\Timer::RefreshList, 0, 'BRING_UpdateList(' . $this->InstanceID . ');');
        $this->RegisterTimer(\Bring\Timer::SendListChangeNotification, 0, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \Bring\Timer::SendListChangeNotification . '",true);');

        self::EnsureCacheDir();
    }

    /**
     * Destroy
     *
     * Entfernt den gemeinsamen Cache (Icons, Katalog), wenn die letzte Liste gelöscht wird.
     *
     * @return void
     */
    public function Destroy(): void
    {
        //Never delete this line!
        parent::Destroy();
        if (count(array_diff(IPS_GetInstanceListByModuleID(\Bring\GUID::List), [$this->InstanceID])) === 0) {
            foreach (glob(self::CacheDir() . '/*.{png,json}', GLOB_BRACE) ?: [] as $File) {
                @unlink($File);
            }
            @rmdir(self::CacheDir());
        }
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->SetTimerInterval(\Bring\Timer::RefreshList, 0);
        //Never delete this line!
        parent::ApplyChanges();
        // Buffer immer initialisieren, auch bei inaktivem Parent
        $this->ParentID = 0;
        $this->UserDefinedItems = [];
        $this->LastUpdate = 0;
        $this->List = [
            'purchase'=> [],
            'recently'=> []
        ];
        self::EnsureCacheDir();

        $this->UnregisterProfile('BRING.Reload');
        $this->UnregisterProfile('BRING.Notify');
        if ($this->ReadPropertyBoolean(\Bring\Property::EnableTextboxVariable)) {
            $this->RegisterVariableString(
                \Bring\Variable::TextBox,
                $this->Translate('Purchase'),
                \Bring\VariablePresentation::TextBox(),
                1
            );
            $this->EnableAction(\Bring\Variable::TextBox);
        } else {
            $this->UnregisterVariable(\Bring\Variable::TextBox);
        }

        if ($this->ReadPropertyBoolean(\Bring\Property::EnableRefreshIntegerVariable)) {
            $this->RegisterVariableInteger(
                \Bring\Variable::Reload,
                $this->Translate('Reload List'),
                \Bring\VariablePresentation::Reload(fn (string $Text): string => $this->Translate($Text)),
                2
            );
            $this->EnableAction(\Bring\Variable::Reload);
        } else {
            $this->UnregisterVariable(\Bring\Variable::Reload);
        }

        if ($this->ReadPropertyBoolean(\Bring\Property::EnableNotificationIntegerVariable)) {
            $this->RegisterVariableString(
                \Bring\Variable::Notify,
                $this->Translate('Send Notification'),
                \Bring\VariablePresentation::Notify(fn (string $Text): string => $this->Translate($Text)),
                3
            );
            $this->EnableAction(\Bring\Variable::Notify);
        } else {
            $this->UnregisterVariable(\Bring\Variable::Notify);
        }

        if ($this->ReadPropertyBoolean(\Bring\Property::EnableNotificationStringVariable)) {
            $this->RegisterVariableString(
                \Bring\Variable::UrgentItem,
                $this->Translate('Send Urgent Item Notification'),
                \Bring\VariablePresentation::UrgentItem(),
                4
            );
            $this->EnableAction(\Bring\Variable::UrgentItem);
        } else {
            $this->UnregisterVariable(\Bring\Variable::UrgentItem);
        }

        // Ob die Kachel oder die Liste der Variablen erscheint, stellt der Nutzer je Kachel in der Visualisierung ein.
        $this->SetVisualizationType($this->GetHtmlVisualizationType());

        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }

        $this->RegisterParent();
        $this->UpdateSummary();
        $this->LoadListData();
        // Bei Erfolg hat UpdateList die Kachel schon versorgt, sonst zeigt sie den Grund.
        if ($this->GetStatus() != IS_ACTIVE) {
            $this->PushTile();
        }
    }

    /**
     * MessageSink
     * Interne Funktion des SDK.
     *
     * @param  int $TimeStamp
     * @param  int $SenderID
     * @param  int $Message
     * @param  array $Data
     * @return void
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->KernelReady();
                break;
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
        if ($this->IORequestAction($Ident, $Value)) {
            return;
        }
        switch ($Ident) {
            case \Bring\Variable::TextBox:
                $Diff = \Bring\ItemList::Diff($this->GetValue(\Bring\Variable::TextBox), (string) $Value);
                $this->SendDebug('Add', $Diff['add'], 0);
                $this->SendDebug('Delete', $Diff['delete'], 0);
                $this->SendDebug('Change', $Diff['change'], 0);
                // Jede Funktion meldet ihren Fehler selbst per echo, die Schleifen laufen trotzdem weiter.
                foreach ($Diff['delete'] as $DeleteItem) {
                    $this->AddToRecentlyItem($DeleteItem['itemId'], $DeleteItem['specification']);
                }
                foreach (array_merge($Diff['add'], $Diff['change']) as $AddItem) {
                    $this->AddItem($AddItem['itemId'], $AddItem['specification']);
                }
                $ListChanged = count($Diff['add']) + count($Diff['delete']) + count($Diff['change']) > 0;
                if ($ListChanged) {
                    $this->UpdateList();
                    $this->SetTimerInterval(\Bring\Timer::SendListChangeNotification, $this->ReadPropertyInteger(\Bring\Property::AutomaticallySendNotification) * 1000);
                }
                break;
            case \Bring\Variable::Reload:
                $this->UpdateList();
                break;
            case \Bring\Variable::Notify:
                if ($this->SendNotify((string) $Value)) {
                    $this->PushTileNotice('Notification sent', 'ok');
                }
                break;
            case \Bring\Variable::UrgentItem:
                if ($this->SendUrgentItemNotify((string) $Value)) {
                    $this->PushTileNotice('Notification sent', 'ok');
                }
                break;
            case \Bring\Timer::SendListChangeNotification:
                $this->SetTimerInterval(\Bring\Timer::SendListChangeNotification, 0);
                $this->SendNotify(\Bring\Api\NotificationTypes::CHANGED_LIST);
                break;
            case \Bring\TileAction::Reload:
                // Die Kachel fordert beim Start ihre Daten an und zeichnet erst dann
                $this->PushTile();
                break;
            case \Bring\TileAction::Icons:
                $this->PushTileIcons($Value);
                break;
            case \Bring\TileAction::ReloadList:
                // Neu laden aus der Kachel; UpdateList versorgt die Kachel, Fehler meldet sie selbst
                if (!$this->UpdateList()) {
                    $this->PushTile();
                }
                break;
            case \Bring\TileAction::Purchased:
            case \Bring\TileAction::AddItem:
            case \Bring\TileAction::EditSpecification:
            case \Bring\TileAction::RenameItem:
            case \Bring\TileAction::RemoveItem:
                $this->SendDebug('Action: ' . $Ident, $Value, 0);
                $Item = self::DecodeTileItem($Value);
                if ($Item === null) {
                    echo $this->Translate('Error on change the list') . PHP_EOL;
                } else {
                    $this->ProcessTileItemAction($Ident, $Item);
                }
                // Immer den Stand senden: Die Kachel wartet nach jeder Bedienung auf neue Daten
                $this->PushTile();
                break;
            default:
                $this->SendDebug('Action: ' . $Ident, $Value, 0);
                break;
        }
    }

    /**
     * GetVisualizationTile
     * Interne Funktion des SDK. Liefert die Kachel: Gerüst, Stil und Skripte aus libs/tile und tile.js des Moduls,
     * dazu eingebettet die aktuellen Daten, die Artikelbilder (jedes nur einmal) und die Artikelnamen für die Suche.
     *
     * @return string
     */
    public function GetVisualizationTile(): string
    {
        $Data = $this->GetTileData();
        $Icons = [];
        foreach (array_merge($Data['purchase'], $Data['recently']) as $Item) {
            $Key = $Item['icon'];
            if (($Key === '') || isset($Icons[$Key])) {
                continue;
            }
            $Icon = self::ReadCachedIcon(\Bring\CachePath::IconFile(self::CacheDir(), $Key));
            if ($Icon !== '') {
                $Icons[$Key] = $Icon;
            }
        }
        $Texts = [];
        foreach (self::TileTexts as $Text) {
            $Texts[$Text] = $this->Translate($Text);
        }
        $Config = [
            'instance' => $this->InstanceID,
            'texts'    => $Texts,
            'data'     => $Data,
            'icons'    => $Icons,
            'catalog'  => $this->GetTileCatalog()
        ];
        // Artikelnamen können von anderen Nutzern einer geteilten Liste stammen: Das JSON ist für den Einsatz in <script> abgesichert.
        $Dir = dirname(__DIR__) . '/libs/tile/';
        $Tile = strtr((string) file_get_contents($Dir . 'tile.html'), [
            '/*CONFIG*/null' => json_encode($Config, self::TileJsonFlags),
            '/*STYLE*/'      => (string) file_get_contents($Dir . 'tile.css'),
            '/*CORE*/'       => (string) file_get_contents($Dir . 'tile.js'),
            '/*MODULE*/'     => (string) file_get_contents(__DIR__ . '/tile.js')
        ]);
        $this->SendDebug('TileSize Bytes', strlen($Tile), 0);
        return $Tile;
    }

    /**
     * UpdateList
     *
     * @return bool
     */
    public function UpdateList(): bool
    {
        $Result = $this->GetList();
        if (!$Result) {
            return false;
        }
        $Result['purchase'] ??= [];
        $Result['recently'] ??= [];
        // Eigene Artikel und ihre in der Bring-App zugeordneten Bilder bei jeder Aktualisierung mitlesen,
        // sonst erscheint ein dort geändertes Bild erst nach dem Übernehmen der Konfiguration.
        $ListDetail = $this->GetListDetail();
        if ($ListDetail === false) {
            return false;
        }
        $this->UserDefinedItems = \Bring\ItemList::UserIcons($ListDetail);
        $OldList = $this->List;
        $this->List = $Result;
        $this->LastUpdate = time();
        $this->SendDebug('LIST', $Result, 0);

        // Den Artikelkatalog regelmäßig erneuern (nicht bei jeder Aktualisierung).
        $CatalogFile = self::CatalogFile($this->ReadAttributeString(\Bring\Attribute::ListLocale));
        if (($CatalogFile === '') || !file_exists($CatalogFile) || ((time() - (int) filemtime($CatalogFile)) > self::CatalogMaxAge)) {
            $this->LoadLocal();
        }

        $this->UpdateTextboxVariable();
        $this->PushTile();
        return true;
    }

    /**
     * GetList
     *
     * Lädt die Liste neu, und gibt sie alls Array zurück.
     * Public, damit eigene Umsetzungen z.B. mit HTML-Boxen möglich sind.
     *
     * @return array|false
     */
    public function GetList(): array|false
    {
        $JSON = \Bring\Api::GetList($this->ReadPropertyString(\Bring\Property::ListUuid));
        $Result = $this->SendToIO($JSON);
        if ($Result === false) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return $Result;
    }

    /**
     * SendNotify
     *
     * @param  string $NotificationType
     * @return bool
     */
    public function SendNotify(string $NotificationType): bool
    {
        $this->SendDebug(__FUNCTION__, '', 0);
        if (!in_array($NotificationType, [\Bring\Api\NotificationTypes::CHANGED_LIST, \Bring\Api\NotificationTypes::GOING_SHOPPING, \Bring\Api\NotificationTypes::SHOPPING_DONE], true)) {
            echo $this->Translate('Invalid notification type') . PHP_EOL;
            return false;
        }
        $JSON = \Bring\Api::SendNotification(
            $this->ReadPropertyString(\Bring\Property::ListUuid),
            $NotificationType
        );
        $Result = $this->SendToIO($JSON);
        if ($Result === false) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return true;
    }

    /**
     * SendUrgentItemNotify
     *
     * @param  string $NotificationType
     * @return bool
     */
    public function SendUrgentItemNotify(string $ItemName): bool
    {
        $this->SendDebug(__FUNCTION__, '', 0);
        if (trim($ItemName) === '') {
            echo $this->Translate('Item name must not be empty') . PHP_EOL;
            return false;
        }
        $JSON = \Bring\Api::SendNotification(
            $this->ReadPropertyString(\Bring\Property::ListUuid),
            \Bring\Api\NotificationTypes::URGENT_MESSAGE,
            $ItemName
        );
        $Result = $this->SendToIO($JSON);
        if ($Result === false) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return true;
    }

    /**
     * AddItem
     *
     * @param  string $ItemName
     * @param  string $Specification
     * @return bool
     */
    public function AddItem(string $ItemName, string $Specification): bool
    {
        $this->SendDebug(__FUNCTION__, $ItemName, 0);
        if (trim($ItemName) === '') {
            echo $this->Translate('Item name must not be empty') . PHP_EOL;
            return false;
        }
        $JSON = \Bring\Api::AddItem(
            $this->ReadPropertyString(\Bring\Property::ListUuid),
            $ItemName,
            $Specification
        );
        $Result = $this->SendToIO($JSON);
        if ($Result === false) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return true;
    }

    /**
     * AddToRecentlyItem
     *
     * @param  string $ItemName
     * @param  string $Specification
     * @return bool
     */
    public function AddToRecentlyItem(string $ItemName, string $Specification): bool
    {
        $this->SendDebug(__FUNCTION__, $ItemName, 0);
        if (trim($ItemName) === '') {
            echo $this->Translate('Item name must not be empty') . PHP_EOL;
            return false;
        }
        $JSON = \Bring\Api::AddToRecentlyItem(
            $this->ReadPropertyString(\Bring\Property::ListUuid),
            $ItemName,
            $Specification
        );
        $Result = $this->SendToIO($JSON);
        if ($Result === false) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return true;
    }

    /**
     * RemoveItem
     *
     * Entfernt einen Artikel ganz aus der Liste (aus „Kaufen“ und „Zuletzt verwendet“).
     *
     * @param  string $ItemName
     * @return bool
     */
    public function RemoveItem(string $ItemName): bool
    {
        $this->SendDebug(__FUNCTION__, $ItemName, 0);
        if (trim($ItemName) === '') {
            echo $this->Translate('Item name must not be empty') . PHP_EOL;
            return false;
        }
        $JSON = \Bring\Api::RemoveItem(
            $this->ReadPropertyString(\Bring\Property::ListUuid),
            $ItemName
        );
        $Result = $this->SendToIO($JSON);
        if ($Result === false) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return true;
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
        $Lists = $this->ReadAttributeArray(\Bring\Attribute::AllLists);
        $Values = [];
        foreach ($Lists as $List) {
            $Values[] = [
                'caption'=> $List[\Bring\Attribute::Name],
                'value'  => $List[\Bring\Property::ListUuid]
            ];
        }
        $Form['elements'][0]['items'][0]['options'] = $Values;
        return json_encode($Form);
    }

    /**
     * KernelReady
     * Wird ausgeführt wenn der Kernel hochgefahren wurde.
     *
     * @return void
     */
    protected function KernelReady(): void
    {
        $this->UnregisterMessage(0, IPS_KERNELSTARTED);
        $this->ApplyChanges();
    }

    /**
     * Wird ausgeführt wenn sich der Status vom Parent ändert.
     * @access protected
     */
    protected function IOChangeState(int $State): void
    {
        switch ($State) {
            case IS_ACTIVE:
                $this->ApplyChanges();
                break;
            default:
                // Abgemeldet oder getrennt: Die Zusammenfassung zeigt den Benutzer des Kontos
                $this->UpdateSummary();
                break;
        }
    }
    /**
     * UpdateSummary
     *
     * Zeigt den Benutzer des verbundenen Bring! Kontos als Zusammenfassung im Objektbaum (nur Anzeige, keine Datenquelle).
     * Das Konto beantwortet die Frage ohne Anfrage an Bring. Ohne Konto bzw. ohne Anmeldung bleibt die Zusammenfassung leer.
     *
     * @return void
     */
    private function UpdateSummary(): void
    {
        $User = '';
        if ($this->ParentID > 0) {
            $Result = @$this->SendDataToParent(\Bring\Api::GetUser());
            $User = is_string($Result) ? @unserialize($Result, ['allowed_classes' => false]) : '';
        }
        $this->SetSummary(is_string($User) ? $User : '');
    }

    /**
     * LoadListData
     *
     * Lädt die Listen des Kontos und die Daten der gewählten Liste und setzt den Status der Instanz.
     * Nach dem ersten fehlgeschlagenen Request folgen keine weiteren Anfragen (der Fehler ist bereits gemeldet).
     *
     * @return void
     */
    private function LoadListData(): void
    {
        if (!$this->HasActiveParent()) {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        $AllLists = $this->GetLists();
        if ($AllLists === false) {
            $this->SetStatus(self::StatusRequestError);
            return;
        }
        $this->WriteAttributeArray(\Bring\Attribute::AllLists, $AllLists);
        $Values = [];
        foreach ($AllLists as $List) {
            $Values[] = [
                'caption'=> $List[\Bring\Attribute::Name],
                'value'  => $List[\Bring\Property::ListUuid]
            ];
        }
        $this->UpdateFormField(\Bring\Property::ListUuid, 'options', json_encode($Values));
        $ListUuid = $this->ReadPropertyString(\Bring\Property::ListUuid);
        if ($ListUuid === '') {
            $this->SetStatus(self::StatusNoList);
            return;
        }
        if (!\Bring\Api::IsValidUuid($ListUuid)) {
            echo $this->Translate('Invalid list ID') . PHP_EOL;
            $this->SetStatus(self::StatusNoList);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
        $this->LoadLocal();
        // UpdateList lädt die Artikel und die eigenen Artikel der Liste (mit den zugeordneten Bildern)
        if (!$this->UpdateList()) {
            $this->SetStatus(self::StatusRequestError);
            return;
        }
        $this->SetTimerInterval(\Bring\Timer::RefreshList, $this->ReadPropertyInteger(\Bring\Property::RefreshInterval) * 1000);
    }

    /**
     * GetHtmlVisualizationType
     *
     * Liefert den Visualisierungstyp der eigenen HTML-Kachel.
     * Ab Symcon 9.1 zeigt der Typ HTML-Vollbild (2) die HTML-Kachel auch im Vollbild, vorher gibt es nur HTML (1).
     * Die Kernel-Konstanten INSTANCE_VISUALIZATION_TYPE_* fehlen in älteren Versionen (auch _HTML), daher
     * werden nur die eigenen Werte aus \Bring\VisualizationType gesetzt. Die Konstante
     * INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN dient nur per defined() als Erkennung von 9.1. Sie darf
     * nie selbst per define() angelegt werden: Das wirkt global im PHP-Worker und würde die Erkennung
     * dieses und anderer Module verfälschen.
     *
     * @return int
     */
    private function GetHtmlVisualizationType(): int
    {
        return defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN')
            ? \Bring\VisualizationType::HtmlFullscreen
            : \Bring\VisualizationType::Html;
    }

    /**
     * SendToIO
     *
     * Sendet eine Anfrage an die Bring Account Instanz und gibt die dekodierte Antwort zurück.
     * Im Fehlerfall wird die Meldung per echo an den Aufrufer gemeldet und false zurückgegeben.
     *
     * @param  string $JSON
     * @return mixed
     */
    private function SendToIO(string $JSON): mixed
    {
        $Result = $this->SendDataToParent($JSON);
        if (!is_string($Result)) {
            // Die SDK-Signatur verspricht einen String, bei einem Fehler im Account liefert Symcon aber false.
            // Der Account hat den Fehler bereits an den Aufrufer gemeldet.
            return false;
        }
        if ($Result === '') {
            echo $this->Translate('Request to Bring failed') . PHP_EOL;
            return false;
        }
        // Auch serialize(false) vom Account bedeutet: Fehler ist bereits gemeldet.
        return unserialize($Result, ['allowed_classes' => false]);
    }

    /**
     * GetLists
     *
     * @return array|false Listen des Benutzers, false bei einem Fehler (der Fehler ist bereits gemeldet)
     */
    private function GetLists(): array|false
    {
        $Result = $this->SendToIO(\Bring\Api::GetLists());
        if (!is_array($Result)) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return $Result['lists'] ?? [];
    }

    /**
     * GetListDetail
     *
     * @return array|false Details der Liste, false bei einem Fehler (der Fehler ist bereits gemeldet)
     */
    private function GetListDetail(): array|false
    {
        $JSON = \Bring\Api::GetListDetail($this->ReadPropertyString(\Bring\Property::ListUuid));
        $Result = $this->SendToIO($JSON);
        if (!is_array($Result)) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return $Result;
    }

    /**
     * UpdateTextboxVariable
     *
     * @return void
     */
    private function UpdateTextboxVariable(): void
    {
        if (!$this->ReadPropertyBoolean(\Bring\Property::EnableTextboxVariable)) {
            return;
        }

        $List = $this->List;
        $Purchase = [];
        foreach ($List['purchase'] as $Item) {
            $Purchase[] = $Item['name'] . ($Item['specification'] ? ' (' . trim($Item['specification']) . ')' : '');
        }
        $this->SetValue(\Bring\Variable::TextBox, implode("\r\n", $Purchase));
    }

    /**
     * GetTileData
     *
     * Daten der Kachel: Zustand der Instanz, Zeitpunkt des letzten Abrufs, beide Listen und die Bedienelemente.
     * Bedienelemente zu Statusvariablen erscheinen nur, wenn es die Variable gibt und der Nutzer ihre Aktion nicht deaktiviert hat.
     *
     * @return array
     */
    private function GetTileData(): array
    {
        $List = $this->List;
        $Data = [
            'state'    => $this->GetTileStateText(),
            'stamp'    => $this->LastUpdate,
            'purchase' => [],
            'recently' => [],
            'notify'   => $this->GetTileNotifyOptions(),
            'urgent'   => $this->GetTileVariable(\Bring\Variable::UrgentItem) !== null
        ];
        foreach (['purchase', 'recently'] as $Part) {
            foreach (($List[$Part] ?? []) as $Item) {
                $Name = (string) ($Item['name'] ?? '');
                if ($Name === '') {
                    continue;
                }
                $Data[$Part][] = [
                    'name'          => $Name,
                    'specification' => (string) ($Item['specification'] ?? ''),
                    'icon'          => $this->GetIconKey($Name)
                ];
            }
        }
        return $Data;
    }

    /**
     * GetTileStateText
     *
     * @return string Englischer Text zum Zustand der Instanz (übersetzt die Kachel), leer wenn die Instanz aktiv ist
     */
    private function GetTileStateText(): string
    {
        switch ($this->GetStatus()) {
            case IS_ACTIVE:
                return '';
            case self::StatusNoList:
                return 'No list selected';
            case self::StatusRequestError:
                return 'Request to Bring failed';
        }
        return 'Not connected';
    }

    /**
     * GetTileVariable
     *
     * @param  string $Ident
     * @return array|null Daten der Statusvariable (IPS_GetVariable), null wenn sie fehlt oder ihre Aktion deaktiviert ist
     */
    private function GetTileVariable(string $Ident): ?array
    {
        $VariableId = @IPS_GetObjectIDByIdent($Ident, $this->InstanceID);
        if (!is_int($VariableId) || !IPS_VariableExists($VariableId)) {
            return null;
        }
        $Variable = IPS_GetVariable($VariableId);
        if (($Variable['VariableCustomAction'] ?? 0) == self::VariableActionDisabled) {
            return null;
        }
        return $Variable;
    }

    /**
     * GetTileNotifyOptions
     *
     * Optionen der Variable „Sende Benachrichtigung“ für die Kachel. Beschriftung und Farbe stammen aus der
     * wirksamen Darstellung der Variable (eigene vor Standard), sonst aus der Darstellung des Moduls.
     *
     * @return array Je Option value, caption und color (-1 = keine Farbe)
     */
    private function GetTileNotifyOptions(): array
    {
        $Variable = $this->GetTileVariable(\Bring\Variable::Notify);
        if ($Variable === null) {
            return [];
        }
        $Valid = [\Bring\Api\NotificationTypes::GOING_SHOPPING, \Bring\Api\NotificationTypes::SHOPPING_DONE, \Bring\Api\NotificationTypes::CHANGED_LIST];
        $Presentations = [
            $Variable['VariableCustomPresentation'] ?? [],
            $Variable['VariablePresentation'] ?? [],
            \Bring\VariablePresentation::Notify(fn (string $Text): string => $this->Translate($Text))
        ];
        foreach ($Presentations as $Presentation) {
            $Options = is_array($Presentation) ? ($Presentation['OPTIONS'] ?? []) : [];
            if (is_string($Options)) {
                $Options = json_decode($Options, true);
            }
            if (!is_array($Options)) {
                continue;
            }
            $Result = [];
            foreach ($Options as $Option) {
                if (!is_array($Option) || !in_array($Option['Value'] ?? null, $Valid, true)) {
                    continue;
                }
                $Result[] = [
                    'value'   => $Option['Value'],
                    'caption' => (string) ($Option['Caption'] ?? $Option['Value']),
                    'color'   => (int) ($Option['Color'] ?? -1)
                ];
            }
            if (count($Result) > 0) {
                return $Result;
            }
        }
        return [];
    }

    /**
     * GetTileCatalog
     *
     * @return string[] Artikelnamen (Katalog der Listensprache und eigene Artikel) für die Suche der Kachel
     */
    private function GetTileCatalog(): array
    {
        $Names = [];
        $File = self::CatalogFile($this->ReadAttributeString(\Bring\Attribute::ListLocale));
        if (($File !== '') && file_exists($File)) {
            $Names = array_filter($this->ReadCatalog($File), 'is_string');
        }
        $Names = array_merge(array_values($Names), array_map('strval', array_keys($this->UserDefinedItems)));
        return array_values(array_unique(array_filter($Names, fn ($Name): bool => is_string($Name) && ($Name !== ''))));
    }

    /**
     * PushTile
     *
     * Sendet die aktuellen Daten an die Kachel.
     *
     * @return void
     */
    private function PushTile(): void
    {
        $this->UpdateVisualizationValue(json_encode(['type' => 'state', 'data' => $this->GetTileData()], self::TileJsonFlags));
    }

    /**
     * PushTileNotice
     *
     * Zeigt einen Hinweis in der Kachel.
     *
     * @param  string $Text Englischer Text (übersetzt die Kachel)
     * @param  string $Class Art des Hinweises: 'ok' = erledigt, '' = Fehler
     * @return void
     */
    private function PushTileNotice(string $Text, string $Class): void
    {
        $this->UpdateVisualizationValue(json_encode(['type' => 'notice', 'text' => $Text, 'cls' => $Class], self::TileJsonFlags));
    }

    /**
     * PushTileIcons
     *
     * Sendet der Kachel die angeforderten Artikelbilder aus dem Cache.
     *
     * @param  mixed $Value JSON-Liste der Schlüssel (siehe GetIconKey)
     * @return void
     */
    private function PushTileIcons(mixed $Value): void
    {
        $Keys = is_string($Value) ? json_decode($Value, true) : null;
        if (!is_array($Keys)) {
            return;
        }
        $Icons = [];
        foreach (array_slice($Keys, 0, self::TileIconsPerRequest) as $Key) {
            // IconFile lässt nur Dateinamen im Cache-Ordner zu.
            if (!is_string($Key) || ($Key === '') || (strlen($Key) > 100)) {
                continue;
            }
            $Icon = self::ReadCachedIcon(\Bring\CachePath::IconFile(self::CacheDir(), $Key));
            if ($Icon !== '') {
                $Icons[$Key] = $Icon;
            }
        }
        if (count($Icons) > 0) {
            $this->UpdateVisualizationValue(json_encode(['type' => 'icons', 'icons' => $Icons], self::TileJsonFlags));
        }
    }

    /**
     * DecodeTileItem
     *
     * @param  mixed $Value JSON der Kachel mit name und specification
     * @return array|null Artikel mit name, specification und newName (nur beim Umbenennen gefüllt), null bei ungültigen Daten
     */
    private static function DecodeTileItem(mixed $Value): ?array
    {
        $Item = is_string($Value) ? json_decode($Value, true) : null;
        if (!is_array($Item) || !is_string($Item['name'] ?? null) || (trim($Item['name']) === '')) {
            return null;
        }
        $Specification = $Item['specification'] ?? '';
        $NewName = $Item['newName'] ?? '';
        return [
            'name'          => trim($Item['name']),
            'specification' => is_string($Specification) ? trim($Specification) : '',
            'newName'       => is_string($NewName) ? trim($NewName) : ''
        ];
    }

    /**
     * FindItem
     *
     * @param  array $Items
     * @param  string $Name
     * @return int|string|null Index des Artikels mit diesem Namen
     */
    private static function FindItem(array $Items, string $Name): int|string|null
    {
        foreach ($Items as $Index => $Item) {
            if (($Item['name'] ?? '') == $Name) {
                return $Index;
            }
        }
        return null;
    }

    /**
     * ProcessTileItemAction
     *
     * Führt eine Bedienung der Kachel an einem Artikel aus und hält die Liste im Buffer aktuell.
     * Fehler melden die aufgerufenen Funktionen selbst.
     *
     * @param  string $Ident Aktion aus \Bring\TileAction
     * @param  array $Item Artikel mit name und specification
     * @return void
     */
    private function ProcessTileItemAction(string $Ident, array $Item): void
    {
        $Items = $this->List;
        $Items['purchase'] = array_values($Items['purchase'] ?? []);
        $Items['recently'] = array_values($Items['recently'] ?? []);
        $NewName = $Item['newName'] ?? '';
        unset($Item['newName']);
        switch ($Ident) {
            case \Bring\TileAction::RemoveItem:
                if (!$this->RemoveItem($Item['name'])) {
                    return;
                }
                foreach (['purchase', 'recently'] as $Part) {
                    $Index = self::FindItem($Items[$Part], $Item['name']);
                    if ($Index !== null) {
                        unset($Items[$Part][$Index]);
                    }
                }
                break;
            case \Bring\TileAction::RenameItem:
                // Bring kennt kein Umbenennen (der Name ist die Kennung): neuen Artikel anlegen, dann den alten ganz entfernen.
                $NewName = \Bring\ItemList::UpperFirst($NewName);
                $Index = self::FindItem($Items['purchase'], $Item['name']);
                if ($Index === null) {
                    echo $this->Translate('Error on change the list') . PHP_EOL;
                    return;
                }
                if (!$this->AddItem($NewName, $Item['specification'])) {
                    return;
                }
                // Der neue Name nimmt den Platz des alten ein; gab es ihn schon, bleibt nur ein Eintrag.
                foreach (['purchase', 'recently'] as $Part) {
                    $Existing = self::FindItem($Items[$Part], $NewName);
                    if (($Existing !== null) && !(($Part == 'purchase') && ($Existing === $Index))) {
                        unset($Items[$Part][$Existing]);
                    }
                }
                $Items['purchase'][$Index] = ['name' => $NewName, 'specification' => $Item['specification']];
                if (($NewName != $Item['name']) && !$this->RemoveItem($Item['name'])) {
                    // Der alte Artikel steht noch bei Bring: den wirklichen Stand holen.
                    $this->List = $Items;
                    $this->UpdateList();
                    return;
                }
                break;
            case \Bring\TileAction::Purchased:
                $Index = self::FindItem($Items['purchase'], $Item['name']);
                if ($Index === null) {
                    echo $this->Translate('Error on change the list') . PHP_EOL;
                    return;
                }
                if (!$this->AddToRecentlyItem($Item['name'], $Item['specification'])) {
                    return;
                }
                $Items['recently'][] = $Items['purchase'][$Index];
                unset($Items['purchase'][$Index]);
                break;
            case \Bring\TileAction::AddItem:
                $Item['name'] = \Bring\ItemList::UpperFirst($Item['name']);
                if (!$this->AddItem($Item['name'], $Item['specification'])) {
                    return;
                }
                $Index = self::FindItem($Items['recently'], $Item['name']);
                if ($Index !== null) {
                    $Item = array_merge($Items['recently'][$Index], $Item);
                    unset($Items['recently'][$Index]);
                }
                // Steht der Artikel schon auf der Liste, ändert Bring nur seine Angabe.
                $Index = self::FindItem($Items['purchase'], $Item['name']);
                if ($Index !== null) {
                    $Items['purchase'][$Index]['specification'] = $Item['specification'];
                } else {
                    $Items['purchase'][] = $Item;
                }
                break;
            case \Bring\TileAction::EditSpecification:
                $Index = self::FindItem($Items['purchase'], $Item['name']);
                if ($Index === null) {
                    echo $this->Translate('Error on change the list') . PHP_EOL;
                    return;
                }
                if (!$this->AddItem($Item['name'], $Item['specification'])) {
                    return;
                }
                $Items['purchase'][$Index]['specification'] = $Item['specification'];
                break;
            default:
                return;
        }
        $Items['purchase'] = array_values($Items['purchase']);
        $Items['recently'] = array_values($Items['recently']);
        $this->List = $Items;
        $this->UpdateTextboxVariable();
        $this->SetTimerInterval(\Bring\Timer::SendListChangeNotification, $this->ReadPropertyInteger(\Bring\Property::AutomaticallySendNotification) * 1000);
    }

    /**
     * convertIconName
     *
     * @param  string $Name
     * @return string
     */
    private static function convertIconName(string $Name): string
    {
        return str_replace(['ö', 'ä', 'ü', 'ß'], ['oe', 'ae', 'ue', 'ss'], $Name);
    }

    /**
     * LoadLocal
     *
     * Lädt den Artikelkatalog in der Sprache der Liste, wenn er fehlt, die Sprache gewechselt hat oder älter als CatalogMaxAge ist.
     *
     * @return void
     */
    private function LoadLocal(): void
    {
        $Result = $this->SendToIO(\Bring\Api::GetUserSettings());
        if (!is_array($Result)) {
            return;
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        $List = $this->ReadPropertyString(\Bring\Property::ListUuid);
        foreach (($Result['userlistsettings'] ?? []) as $ListSetting) {
            if (($ListSetting[\Bring\Property::ListUuid] ?? '') != $List) {
                continue;
            }
            $UserSetting = $ListSetting['usersettings'] ?? [];
            $this->SendDebug(__FUNCTION__ . ' UserSetting', $UserSetting, 0);
            $ListLocale = array_column($UserSetting, 'value', 'key')['listArticleLanguage'] ?? '';
            $this->SendDebug(__FUNCTION__ . ' ListLocal', $ListLocale, 0);
            // Die Sprache stammt aus der API-Antwort und wird Dateiname und URL: nur gültige Sprachcodes zulassen.
            $File = self::CatalogFile((string) $ListLocale);
            if ($File === '') {
                $this->SendDebug(__FUNCTION__, 'Invalid list locale', 0);
                return;
            }
            $Outdated = ($this->ReadAttributeString(\Bring\Attribute::ListLocale) != $ListLocale)
                || !file_exists($File)
                || ((time() - (int) filemtime($File)) > self::CatalogMaxAge);
            if (!$Outdated) {
                return;
            }
            $Url = sprintf(\Bring\Api::BringLocalesURL, $ListLocale);
            $this->SendDebug(__FUNCTION__ . ' Url', $Url, 0);
            $Catalog = @Sys_GetURLContentEx($Url, ['Timeout' => 5000]);
            if (!$Catalog || !is_array(json_decode($Catalog, true))) {
                // Der bisherige Katalog (falls vorhanden) bleibt erhalten.
                $this->SendDebug(__FUNCTION__, 'Catalog download failed', 0);
                return;
            }
            $this->SendDebug(__FUNCTION__, strlen($Catalog) . ' bytes', 0);
            if (!is_dir(dirname($File))) {
                @mkdir(dirname($File), 0777, true);
            }
            file_put_contents($File, $Catalog);
            $this->CatalogCache = null;
            $this->WriteAttributeString(\Bring\Attribute::ListLocale, (string) $ListLocale);
            return;
        }
    }

    /**
     * ReadCatalog
     *
     * Liest den Artikelkatalog. Die Datei wird je Aufruf nur einmal gelesen (nicht für jeden Artikel).
     *
     * @param  string $File
     * @return array
     */
    private function ReadCatalog(string $File): array
    {
        if ($this->CatalogCache === null) {
            $this->CatalogCache = json_decode((string) file_get_contents($File), true) ?? [];
        }
        return $this->CatalogCache;
    }

    /**
     * TranslateItemNameFromUserLocal
     *
     * @param  string $Name
     * @return string
     */
    private function TranslateItemNameFromUserLocal(string $Name, bool &$Found = false): string
    {
        $File = self::CatalogFile($this->ReadAttributeString(\Bring\Attribute::ListLocale));
        if (($File === '') || !file_exists($File)) {
            return $Name;
        }
        $Index = array_search($Name, $this->ReadCatalog($File));
        if ($Index === false) {
            return $Name;
        }
        $Found = true;
        return $Index;
    }

    /**
     * CacheDir
     *
     * @return string
     */
    private static function CacheDir(): string
    {
        return sys_get_temp_dir() . '/SymconBring';
    }

    /**
     * EnsureCacheDir
     *
     * Legt den Cache-Ordner an (auch wenn mehrere Instanzen gleichzeitig starten).
     * Ohne Cache-Ordner arbeitet die Instanz weiter, nur Icons und Katalog werden dann nicht zwischengespeichert.
     *
     * @return void
     */
    private static function EnsureCacheDir(): void
    {
        $Path = self::CacheDir();
        if (!is_dir($Path)) {
            @mkdir($Path, 0777, true);
        }
    }

    /**
     * CatalogFile
     *
     * Pfad der Katalogdatei zur Sprache oder ein leerer String bei ungültigem Sprachcode.
     *
     * @param  string $ListLocale
     * @return string
     */
    private static function CatalogFile(string $ListLocale): string
    {
        return \Bring\CachePath::CatalogFile(self::CacheDir(), $ListLocale);
    }

    /**
     * ReadCachedIcon
     *
     * Liest ein Icon aus dem Cache. Leere oder beschädigte Dateien (z.B. nach einem Netzwerkfehler) zählen als nicht vorhanden.
     *
     * @param  string $File
     * @return string Data-URI oder leerer String
     */
    private static function ReadCachedIcon(string $File): string
    {
        if (!file_exists($File)) {
            return '';
        }
        $Data = (string) file_get_contents($File);
        if (!\Bring\CachePath::IsPng($Data)) {
            return '';
        }
        return 'data:image/png;base64,' . base64_encode($Data);
    }

    /**
     * GetIconKey
     *
     * Liefert den Schlüssel (Dateiname im Cache ohne Endung) des Bildes zu einem Artikel und sorgt dafür,
     * dass das Bild im Cache liegt. Artikel ohne eigenes Bild erhalten das Bild ihres Anfangsbuchstabens.
     *
     * @param  string $Name Artikelname
     * @return string Schlüssel oder leerer String, wenn kein Bild geladen werden konnte
     */
    private function GetIconKey(string $Name): string
    {
        $UserDefinedItems = $this->UserDefinedItems;
        if (array_key_exists($Name, $UserDefinedItems)) {
            $Index = true;
            $Name = mb_strtolower((string) $UserDefinedItems[$Name]);
        } else {
            // Index wird hier zum Flag: true, wenn der Artikel im Katalog gefunden wurde.
            $Index = false;
            $Name = mb_strtolower($this->TranslateItemNameFromUserLocal($Name, $Index));
        }
        $IconName = self::convertIconName($Name);
        // Nur bekannte Artikel haben ein eigenes Bild bei Bring.
        if ($this->IconAvailable($IconName, $Index !== false)) {
            return $IconName;
        }
        // Kein eigenes Bild: Bild des Anfangsbuchstabens verwenden.
        $IconName = self::convertIconName(mb_substr($Name, 0, 1));
        return $this->IconAvailable($IconName, true) ? $IconName : '';
    }

    /**
     * IconAvailable
     *
     * Prüft, ob ein Bild im Cache liegt, und lädt es bei Bedarf von Bring. Fehlgeschlagene Downloads werden nicht gespeichert.
     *
     * @param  string $IconName
     * @param  bool $Download true: fehlendes Bild von Bring laden
     * @return bool
     */
    private function IconAvailable(string $IconName, bool $Download): bool
    {
        if ($IconName === '') {
            return false;
        }
        $File = \Bring\CachePath::IconFile(self::CacheDir(), $IconName);
        // Leere oder abgebrochene Dateien (kleiner als die PNG-Signatur) zählen als nicht vorhanden.
        if (file_exists($File) && (filesize($File) > 8)) {
            return true;
        }
        if (!$Download) {
            return false;
        }
        $this->SendDebug(__FUNCTION__, $IconName, 0);
        $Icon = $this->LoadImage('items/' . \Bring\CachePath::UrlSegment($IconName));
        if ($Icon === '') {
            return false;
        }
        file_put_contents($File, $Icon);
        return true;
    }

    /**
     * LoadImage
     *
     * Lädt ein Icon von Bring. Gibt nur gültige PNG-Daten zurück, sonst einen leeren String.
     *
     * @param  string $Uri bereits URL-kodiert
     * @return string
     */
    private function LoadImage(string $Uri): string
    {
        $Url = \Bring\Api::BringImagesURL . $Uri . '.png';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_URL, $Url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, \Bring\Api::GetWebHeader());
        curl_setopt($ch, CURLOPT_ENCODING, 'gzip,deflate');
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 3000);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, 5000);
        /** @var array $_IPS */
        $this->SendDebug('RequestURL:' . $_IPS['THREAD'], $Url, 0);
        $response = curl_exec($ch);
        $HttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_errno = curl_errno($ch);
        $this->SendDebug('HttpCode:' . $_IPS['THREAD'], $HttpCode, 0);
        $this->SendDebug('curl_errno:' . $_IPS['THREAD'], $curl_errno, 0);
        if (!is_string($response) || ($HttpCode != 200) || !\Bring\CachePath::IsPng($response)) {
            $this->SendDebug('Result:' . $_IPS['THREAD'], 'No valid PNG', 0);
            return '';
        }
        $this->SendDebug('Result:' . $_IPS['THREAD'], strlen($response) . ' bytes', 0);
        return $response;
    }
}
