<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace BringConfigurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace BringConfigurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace BringConfigurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ParentIOHelper.php') . '}');
require_once dirname(__DIR__) . '/libs/BringAPI.php';
require_once dirname(__DIR__) . '/libs/Constants.php';

/**
 * BringConfigurator
 *
 * @project       Bring
 * @file          module.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @property int $ParentID
 * @method int RegisterParent()
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class BringConfigurator extends IPSModuleStrict
{
    use \BringConfigurator\DebugHelper;
    use \BringConfigurator\BufferHelper;
    use \BringConfigurator\InstanceStatus {
        \BringConfigurator\InstanceStatus::MessageSink as IOMessageSink;
        \BringConfigurator\InstanceStatus::RequestAction as IORequestAction;
    }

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
        $this->ParentID = 0;
        // Das Konto erst lesen, wenn der Kernel bereit ist
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }
        $this->RegisterParent();
        $this->UpdateSummary();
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
        if ($Message == IPS_KERNELSTARTED) {
            $this->UnregisterMessage(0, IPS_KERNELSTARTED);
            $this->ApplyChanges();
            return;
        }
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
    }

    /**
     * RequestAction
     * Interne Funktion des SDK. Verarbeitet nur den Statuswechsel des Kontos.
     *
     * @param  string $Ident
     * @param  mixed $Value
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        $this->IORequestAction($Ident, $Value);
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
        if (!$this->HasActiveParent() || (IPS_GetInstance($this->InstanceID)['ConnectionID'] == 0)) {
            $items = [];
            if (IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                $items[] = [
                    'type'    => 'OpenObjectButton',
                    'caption' => 'Open Account Instance',
                    'objectID'=> IPS_GetInstance($this->InstanceID)['ConnectionID']
                ];
            }
            $Form['actions'][] = [
                'type'  => 'PopupAlert',
                'popup' => [
                    'items' => array_merge(
                        [

                            [
                                'type'    => 'Label',
                                'caption' => 'Instance has no active parent.'
                            ]],
                        $items
                    )

                ]
            ];
            return json_encode($Form);
        }
        $Form['actions'][0]['values'] = $this->LoadLists();
        return json_encode($Form);
    }

    /**
     * FilterInstances
     *
     * @param  int $InstanceID
     * @return bool
     */
    protected function FilterInstances(int $InstanceID): bool
    {
        return IPS_GetInstance($InstanceID)['ConnectionID'] == IPS_GetInstance($this->InstanceID)['ConnectionID'];
    }

    /**
     * GetConfigParam
     *
     * @param  mixed $item1
     * @param  int $InstanceID
     * @param  string $ConfigParam
     * @return void
     */
    protected function GetConfigParam(mixed &$item1, int $InstanceID, string $ConfigParam): void
    {
        $item1 = IPS_GetProperty($InstanceID, $ConfigParam);
    }

    /**
     * Wird ausgeführt wenn sich der Status vom Parent ändert (verbunden, getrennt, an- oder abgemeldet).
     * @access protected
     */
    protected function IOChangeState(int $State): void
    {
        $this->UpdateSummary();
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
     * LoadLists
     *
     * @return array
     */
    private function LoadLists(): array
    {
        $Lists = $this->GetLists();
        $IPSDevices = $this->GetIPSInstances(\Bring\GUID::List, \Bring\Property::ListUuid);
        $Values = [];
        foreach ($Lists as $List) {
            $this->SendDebug('List', $List, 0);
            $InstanceID = array_search($List[\Bring\Property::ListUuid], $IPSDevices);
            $Values[] = [
                'name'             => ($InstanceID ? IPS_GetName($InstanceID) : $List['name']),
                'instanceID'       => ($InstanceID ? $InstanceID : 0),
                'create'           => [
                    'moduleID'         => \Bring\GUID::List,
                    'configuration'    => [
                        \Bring\Property::ListUuid => $List[\Bring\Property::ListUuid]
                    ]
                ]
            ];
            if ($InstanceID !== false) {
                unset($IPSDevices[$InstanceID]);
            }
        }
        foreach ($IPSDevices as $InstanceID => $DeviceId) {
            $Values[] = [
                'name'             => IPS_GetName($InstanceID),
                'instanceID'       => $InstanceID,
            ];
        }
        return $Values;
    }

    /**
     * GetLists
     *
     * @return array
     */
    private function GetLists(): array
    {
        $Result = @$this->SendDataToParent(\Bring\Api::GetLists());
        if (!$Result) {
            return [];
        }
        $Result = unserialize($Result, ['allowed_classes' => false]);
        if (!is_array($Result)) {
            return [];
        }
        $this->SendDebug(__FUNCTION__, $Result, 0);
        return $Result['lists'] ?? [];
    }

    /**
     * GetIPSInstances
     *
     * @param  string $GUID
     * @param  string $ConfigParam
     * @return array
     */
    private function GetIPSInstances(string $GUID, string $ConfigParam = ''): array
    {
        $InstanceIDList = array_filter(IPS_GetInstanceListByModuleID($GUID), [$this, 'FilterInstances']);
        $InstanceIDList = array_flip(array_values($InstanceIDList));
        if ($ConfigParam) {
            array_walk($InstanceIDList, [$this, 'GetConfigParam'], $ConfigParam);
        }
        return $InstanceIDList;
    }
}
