<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/AttributeArrayHelper.php') . '}');
eval('declare(strict_types=1);namespace BringList {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/VariableProfileHelper.php') . '}');
require_once dirname(__DIR__) . '/libs/BringAPI.php';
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
 * @property array $UserDefinedItems
 * @property array $List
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
     * Flags für JSON, das in ein <script> eingebettet wird (ohne JSON_HEX_QUOT, das würde die Struktur zerstören).
     */
    private const JsonScriptFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS;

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
        $this->RegisterPropertyBoolean(\Bring\Property::EnableTileDisplay, true);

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

        $this->SetVisualizationType($this->ReadPropertyBoolean(\Bring\Property::EnableTileDisplay) ? $this->GetHtmlVisualizationType() : \Bring\VisualizationType::None);

        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }

        $this->RegisterParent();

        if (!$this->HasActiveParent()) {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        // Nach dem ersten fehlgeschlagenen Request keine weiteren Anfragen senden (der Fehler ist bereits gemeldet).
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
        $ListDetail = $this->GetListDetail();
        if ($ListDetail === false) {
            $this->SetStatus(self::StatusRequestError);
            return;
        }
        $this->UserDefinedItems = $ListDetail;
        $this->SetStatus(IS_ACTIVE);
        $this->LoadLocal();
        $this->UpdateList();
        $this->SetTimerInterval(\Bring\Timer::RefreshList, $this->ReadPropertyInteger(\Bring\Property::RefreshInterval) * 1000);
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
                $this->SendNotify($Value);
                break;
            case \Bring\Variable::UrgentItem:
                $this->SendUrgentItemNotify($Value);
                break;
            case \Bring\Timer::SendListChangeNotification:
                $this->SetTimerInterval(\Bring\Timer::SendListChangeNotification, 0);
                $this->SendNotify(\Bring\Api\NotificationTypes::CHANGED_LIST);
                break;
            case \Bring\TileAction::ReloadList:
                // Neu laden aus der Kachel; UpdateList schickt die Artikel per UpdateVisualizationValue, Fehler meldet sie selbst
                $this->UpdateList();
                break;
            case \Bring\TileAction::Purchased:
                $removeItem = json_decode($Value, true);
                $Items = $this->List;
                $Messages = [];
                foreach ($Items['purchase'] as $Index => $Item) {
                    if ($Item['name'] == $removeItem['name']) {
                        if ($this->AddToRecentlyItem($removeItem['name'], $removeItem['specification'])) {
                            $this->AddVisuUpdateMessage($Messages, 'recently', $Item, '');
                            $this->UpdateVisualizationValue(json_encode($Messages));
                            $Items['recently'][] = $Item;
                            unset($Items['purchase'][$Index]);
                            $this->List = $Items;
                            $this->UpdateTextboxVariable();
                            $this->SetTimerInterval(\Bring\Timer::SendListChangeNotification, $this->ReadPropertyInteger(\Bring\Property::AutomaticallySendNotification) * 1000);
                        }
                        return;
                    }
                }
                echo $this->Translate('Error on change the list') . PHP_EOL;
                break;
            case \Bring\TileAction::AddItem:
                $this->SendDebug('Action: ' . $Ident, $Value, 0);
                $addItem = json_decode($Value, true);
                $addItem['name'] = \Bring\ItemList::UpperFirst($addItem['name']);
                $Items = $this->List;
                $Messages = [];
                $FoundIndex = false;
                $Icon = '';
                if ($this->AddItem($addItem['name'], $addItem['specification'])) {
                    foreach ($Items['recently'] as $Index => $Item) {
                        if ($Item['name'] == $addItem['name']) {
                            $addItem = array_merge($Item, $addItem);
                            $FoundIndex = $Index;
                            break;
                        }
                    }

                    if ($FoundIndex !== false) {
                        unset($Items['recently'][$FoundIndex]);
                    } else {
                        $this->SendDebug('GetIcon: ' . $Ident, $addItem['name'], 0);
                        $Icon = $this->GetIcon($addItem['name']);
                    }
                    $this->AddVisuUpdateMessage($Messages, 'purchase', $addItem, $Icon);
                    $this->UpdateVisualizationValue(json_encode($Messages));
                    $this->SendDebug('addItem', $addItem, 0);
                    $Items['purchase'][] = $addItem;
                    $this->List = $Items;
                    $this->UpdateTextboxVariable();
                    $this->SetTimerInterval(\Bring\Timer::SendListChangeNotification, $this->ReadPropertyInteger(\Bring\Property::AutomaticallySendNotification) * 1000);
                    return;
                }
                break;
            case \Bring\TileAction::EditSpecification:
                $this->SendDebug('Action: ' . $Ident, $Value, 0);
                $editItem = json_decode($Value, true);
                $this->SendDebug('editItem', $editItem, 0);
                $Items = $this->List;
                foreach ($Items['purchase'] as &$Item) {
                    if ($Item['name'] == $editItem['name']) {
                        if ($this->AddItem($editItem['name'], $editItem['specification'])) {
                            $Item['specification'] = $editItem['specification'];
                            $this->List = $Items;
                            $this->UpdateTextboxVariable();
                            $this->SetTimerInterval(\Bring\Timer::SendListChangeNotification, $this->ReadPropertyInteger(\Bring\Property::AutomaticallySendNotification) * 1000);
                        }
                        return;
                    }
                }
                echo $this->Translate('Error on change the list') . PHP_EOL;
                break;
            default:
                $this->SendDebug('Action: ' . $Ident, $Value, 0);
                break;
        }
    }

    /**
     * GetVisualizationTile
     * Interne Funktion des SDK. Liefert das HTML der Kachel mit den aktuellen Artikeln, Bildern und dem Artikelkatalog.
     *
     * @return string
     */
    public function GetVisualizationTile(): string
    {
        $Messages = [];
        // Get current values and push to message array
        $List = $this->List;
        foreach ($List['purchase'] as $Item) {
            $this->AddVisuUpdateMessage($Messages, 'purchase', $Item, $this->GetIcon($Item['name']));
        }
        foreach ($List['recently'] as $Item) {
            $this->AddVisuUpdateMessage($Messages, 'recently', $Item, $this->GetIcon($Item['name']));
        }
        $this->SendDebug(__FUNCTION__, $List, 0);

        // Add static HTML content from file
        $module = file_get_contents(__DIR__ . '/module.html');

        // Add article database
        $LocalCatalog = [];
        $File = self::CatalogFile($this->ReadAttributeString(\Bring\Attribute::ListLocale));
        if (($File !== '') && file_exists($File)) {
            $LocalCatalog = $this->ReadCatalog($File);
        }
        $UserDefinedItems = $this->UserDefinedItems;
        if (count($UserDefinedItems)) {
            $UserDefinedItemIdColumn = array_column($UserDefinedItems, 'itemId');
            $LocalCatalog = array_merge($LocalCatalog, array_combine($UserDefinedItemIdColumn, $UserDefinedItemIdColumn));
        }
        // Artikelnamen können von anderen Nutzern einer geteilten Liste stammen: JSON für den Einsatz in <script> absichern.
        $module = str_replace('const localArticles = {}', 'const localArticles = ' . json_encode($LocalCatalog, self::JsonScriptFlags), $module);

        // Inject current values using the message handling function.
        // Das Nachrichten-JSON wird als JS-String-Literal eingebettet (doppelt kodiert), damit kein Artikelname das Literal oder das Script-Tag verlassen kann.
        $all = $module . '<script>' . 'handleMessage(' . json_encode(json_encode($Messages), self::JsonScriptFlags) . ');' . '</script>';
        $this->SendDebug('TileSize Bytes', strlen($all), 0);
        return $all;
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
        $OldList = $this->List;
        $this->List = $Result;
        $this->SendDebug('LIST', $Result, 0);

        // Den Artikelkatalog regelmäßig erneuern (nicht bei jeder Aktualisierung).
        $CatalogFile = self::CatalogFile($this->ReadAttributeString(\Bring\Attribute::ListLocale));
        if (($CatalogFile === '') || !file_exists($CatalogFile) || ((time() - (int) filemtime($CatalogFile)) > self::CatalogMaxAge)) {
            $this->LoadLocal();
        }

        $this->UpdateTextboxVariable();

        if ($this->ReadPropertyBoolean(\Bring\Property::EnableTileDisplay)) {
            $Messages = [];
            // Artikel, die in der Bring-App gelöscht wurden, aus der Kachel entfernen.
            foreach (\Bring\ItemList::RemovedNames($OldList, $Result) as $Name) {
                $Messages[] = ['ident' => 'remove', 'item' => ['name' => $Name]];
            }
            foreach ($Result['purchase'] as $Item) {
                $this->AddVisuUpdateMessage($Messages, 'purchase', $Item, $this->GetIcon($Item['name']));
            }
            foreach ($Result['recently'] as $Item) {
                $this->AddVisuUpdateMessage($Messages, 'recently', $Item, $this->GetIcon($Item['name']));
            }
            $this->SendDebug('Messages', $Messages, 0);
            $this->UpdateVisualizationValue(json_encode($Messages));
        }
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
        }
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
     * AddVisuUpdateMessage
     *
     * @param  array &$Messages
     * @param  string $Typ
     * @param  array $Item
     * @param  string $Icon
     * @return void
     */
    private static function AddVisuUpdateMessage(array &$Messages, string $Typ, array $Item, string $Icon = ''): void
    {
        $Item['icon'] = $Icon;
        $Messages[] =
          [
              'ident' => $Typ,
              'item'  => $Item
          ];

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
     * GetIcon
     *
     * @param  string $Name
     * @return string
     */
    private function GetIcon(string $Name): string
    {
        $UserDefinedItems = $this->UserDefinedItems;
        $UserDefinedItemIdColumn = array_column($UserDefinedItems, 'itemId');
        $Index = array_search($Name, $UserDefinedItemIdColumn);
        if ($Index === false) {
            // Index wird hier zum Flag: true, wenn der Artikel im Katalog gefunden wurde.
            $Name = mb_strtolower($this->TranslateItemNameFromUserLocal($Name, $Index));
        } else {
            $Name = mb_strtolower($UserDefinedItems[$Index]['userIconItemId']);
        }
        $this->SendDebug(__FUNCTION__ . ' Name', $Name, 0);
        $this->SendDebug(__FUNCTION__, $Index, 0);
        $Path = self::CacheDir();
        $IconName = self::convertIconName($Name);
        $File = \Bring\CachePath::IconFile($Path, $IconName);
        $Cached = self::ReadCachedIcon($File);
        if ($Cached !== '') {
            return $Cached;
        }
        $Icon = '';
        if ($Index !== false) {
            $Icon = $this->LoadImage('items/' . \Bring\CachePath::UrlSegment($IconName));
        }
        if ($Icon === '') {
            // Kein eigenes Icon: Icon des Anfangsbuchstabens verwenden.
            $IconName = self::convertIconName(mb_substr($Name, 0, 1));
            $this->SendDebug(__FUNCTION__, $IconName, 0);
            $File = \Bring\CachePath::IconFile($Path, $IconName);
            $Cached = self::ReadCachedIcon($File);
            if ($Cached !== '') {
                return $Cached;
            }
            $Icon = $this->LoadImage('items/' . \Bring\CachePath::UrlSegment($IconName));
        }
        if ($Icon === '') {
            // Fehlgeschlagene Downloads nicht zwischenspeichern.
            return '';
        }
        file_put_contents($File, $Icon);
        return 'data:image/png;base64,' . base64_encode($Icon);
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
