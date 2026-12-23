<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';
require_once __DIR__ . '/../libs/local.php';

class VariablenPartitioning extends IPSModuleStrict
{
    use VariablenPartitioning\StubsCommonLib;
    use VariablenPartitioningLocalLib;

    public static $null_destination = '-';

    public static $ident_var_pfx = 'VAR_';
    public static $ident_sub_pfx = 'SUB_';

    private static $semaphoreTM = 5 * 1000;

    private static $ac_limit = 10000;

    private $SemaphoreID;

    public function __construct(int $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);
        $this->SemaphoreID = __CLASS__ . '_' . $InstanceID;
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        $this->RegisterPresentationProperty();

        $this->RegisterPropertyInteger('source_varID', 0);
        $this->RegisterPropertyString('destinations', json_encode([]));

        $this->RegisterAttributeInteger('variableType', 0);
        $this->RegisterAttributeInteger('aggregationType', 0);
        $this->RegisterAttributeString('variableData', json_encode([]));

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
    }

    public function Destroy(): void
    {
        if (IPS_InstanceExists($this->InstanceID) == false) {
            $idents = [
                $this->DestinationsVarProfile(),
            ];
            foreach ($idents as $ident) {
                if (IPS_VariableProfileExists($ident)) {
                    IPS_DeleteVariableProfile($ident);
                }
            }
        }
        parent::Destroy();
    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = $this->MigrateDecode($JSONData);
        if ($data == false) {
            return '';
        }
        $changed = $this->MigratePresentationProperty($data);
        return $changed ? $this->MigrateEncode($data) : '';
    }

    public function MessageSink(int $timestamp, int $senderID, int $message, array $data): void
    {
        parent::MessageSink($timestamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY && $this->GetStatus() == IS_ACTIVE) {
            $destination = $this->GetValue('Destination');
            if ($destination != '' && $destination != self::$null_destination) {
                $variableData = $this->GetVariableData();
                if (isset($variableData[$destination]) == false) {
                    $this->ChangeDestination($destination);
                }
            }
        }

        if (IPS_GetKernelRunlevel() == KR_READY && $message == VM_UPDATE && $data[1] == true /* changed */) {
            if ($this->GetStatus() != IS_ACTIVE) {
                $this->SendDebug(__FUNCTION__, 'instance is not active => skip', 0);
                return;
            }
            if ($senderID != $this->ReadPropertyInteger('source_varID')) {
                $this->SendDebug(__FUNCTION__, 'senderID=' . $senderID . ' is not the source variable => skip', 0);
                return;
            }
            $this->SendDebug(__FUNCTION__, 'timestamp=' . $timestamp . ', senderID=' . $senderID . ', message=' . $message . ', data=' . print_r($data, true), 0);
            $this->UpdateVariable($data[0], $data[2], $data[1]);
        }
    }

    private function GetDestinations()
    {
        $destinations = @json_decode($this->ReadPropertyString('destinations'), true);
        return is_array($destinations) ? $destinations : [];
    }

    private function GetVariableData()
    {
        $variableData = @json_decode($this->ReadAttributeString('variableData'), true);
        return is_array($variableData) ? $variableData : [];
    }

    private function IsActiveDestination($destination)
    {
        foreach ($this->GetDestinations() as $d) {
            if ((string) $d['id'] === (string) $destination && ($d['inactive'] ?? false) == false) {
                return true;
            }
        }
        return false;
    }

    private function CheckModuleConfiguration()
    {
        $r = [];

        $source_varID = $this->ReadPropertyInteger('source_varID');
        if (IPS_VariableExists($source_varID) == false) {
            $this->SendDebug(__FUNCTION__, '"source_varID" is needed', 0);
            $r[] = $this->Translate('Source variable must be specified');
        }

        $destinations = $this->GetDestinations();
        if ($destinations != []) {
            $idList = [];
            foreach ($destinations as $destination) {
                $id = $destination['id'];
                if ($id <= 0) {
                    $this->SendDebug(__FUNCTION__, '"id" in "destinations" is needed', 0);
                    $r[] = $this->Translate('Column "id" in field "destinations" must be greater than 0');
                    continue;
                }
                if (in_array($id, $idList)) {
                    $this->SendDebug(__FUNCTION__, 'duplicate "id" in "destinations"', 0);
                    $r[] = $this->Translate('Column "id" in field "destinations" must be unique');
                }
                $idList[] = $id;

                $name = $destination['name'];
                if ($name == '') {
                    $this->SendDebug(__FUNCTION__, '"name" in "destinations" is needed', 0);
                    $r[] = $this->Translate('Column "name" in field "destinations" must be not empty');
                }
            }
        }

        return $r;
    }

    private function CheckModuleUpdate(array $oldInfo, array $newInfo)
    {
        $r = [];

        if ($this->version2num($oldInfo) < $this->version2num('1.2')) {
            $r[] = $this->Translate('The column "ident" is replaced by a continuous counter. A possible use of this ident outside the module must be corrected manually');
        }

        return $r;
    }

    private function CompleteModuleUpdate(array $oldInfo, array $newInfo)
    {
        if ($this->version2num($oldInfo) < $this->version2num('1.2')) {
            $cur_destination = $this->GetValue('Destination');
            $destinations = (array) json_decode($this->ReadPropertyString('destinations'), true);
            $new_destinations = [];
            for ($i = 0; $i < count($destinations); $i++) {
                $ident = $destinations[$i]['ident'];
                $id = $i + 1;

                @$varID = $this->GetIDForIdent(self::$ident_var_pfx . $ident);
                if ($varID) {
                    IPS_SetIdent($varID, self::$ident_var_pfx . $id);
                }
                @$varID = $this->GetIDForIdent(self::$ident_sub_pfx . $ident);
                if ($varID) {
                    IPS_SetIdent($varID, self::$ident_sub_pfx . $id);
                }

                if ($cur_destination == $ident) {
                    $this->SetValue('Destination', $id);
                }

                $destinations[$i]['id'] = $id;
                unset($destinations[$i]['ident']);
            }
            IPS_SetProperty($this->InstanceID, 'destinations', json_encode($destinations));
        }

        return '';
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // Variablenprofile nur ohne Darstellungen anlegen; vorhandene bleiben erhalten
        if ($this->UsePresentation() == false) {
            $this->InstallVarProfiles(false);
        }

        $propertyNames = ['source_varID'];
        $this->MaintainReferences($propertyNames);

        $this->UnregisterMessages([VM_UPDATE]);

        $varIDs = [];
        foreach ($propertyNames as $name) {
            $varIDs[] = $this->ReadPropertyInteger($name);
        }

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            return;
        }

        $destinations = $this->GetDestinations();

        // Profil der Instanz (Auswahl des Ziels) nur ohne Darstellungen
        if ($this->UsePresentation() == false) {
            $this->InstallInstanceVarProfiles();
        }

        $vpos = 1;
        $this->CommonMaintainVariable('Destination', $this->Translate('Destination'), VARIABLETYPE_STRING, $this->DestinationsVarProfile(), $vpos++, true, true);
        $this->MaintainAction('Destination', true);

        $vpos_base = 10;

        $source_varID = $this->ReadPropertyInteger('source_varID');
        if (IPS_VariableExists($source_varID)) {
            $archivID = ((array) IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}'))[0];

            $var = IPS_GetVariable($source_varID);
            $variableType = $var['VariableType'];
            $variableProfile = $var['VariableProfile'];
            $variableCustomProfile = $var['VariableCustomProfile'];
            $loggingStatus = AC_GetLoggingStatus($archivID, $source_varID);
            $aggregationType = AC_GetAggregationType($archivID, $source_varID);
            $ignoreZeros = AC_GetCounterIgnoreZeros($archivID, $source_varID);

            $this->WriteAttributeInteger('variableType', $variableType);
            $this->WriteAttributeInteger('aggregationType', $aggregationType);

            $varList = [];
            foreach ($destinations as $destination) {
                $vpos = $vpos_base;
                $vpos_base += 10;

                $ident = self::$ident_var_pfx . $destination['id'];
                $name = $destination['name'];
                $this->MaintainVariable($ident, $name, $variableType, $variableProfile, $vpos++, true);
                $varList[] = $ident;

                $varID = $this->GetIDForIdent($ident);

                IPS_SetName($varID, $name);
                IPS_SetVariableCustomProfile($varID, $variableCustomProfile);

                $reAggregate = AC_GetLoggingStatus($archivID, $varID) == false || AC_GetAggregationType($archivID, $varID) != $aggregationType;
                AC_SetLoggingStatus($archivID, $varID, $loggingStatus);
                if ($loggingStatus) {
                    AC_SetAggregationType($archivID, $varID, $aggregationType);
                    AC_SetCounterIgnoreZeros($archivID, $varID, $ignoreZeros);
                    if ($reAggregate) {
                        $this->SendDebug(__FUNCTION__, 're-aggregate variable ' . $varID, 0);
                        AC_ReAggregateVariable($archivID, $varID);
                    }
                }

                $subtotal = $destination['subtotal'];
                if ($subtotal) {
                    $ident = self::$ident_sub_pfx . $destination['id'];
                    $name = $destination['name'] . ' (' . $this->Translate('subtotal') . ')';
                    $this->MaintainVariable($ident, $name, $variableType, $variableProfile, $vpos++, true);
                    $varList[] = $ident;

                    $varID = $this->GetIDForIdent($ident);

                    IPS_SetName($varID, $name);
                    IPS_SetVariableCustomProfile($varID, $variableCustomProfile);

                    $reAggregate = AC_GetLoggingStatus($archivID, $varID) == false || AC_GetAggregationType($archivID, $varID) != $aggregationType;
                    AC_SetLoggingStatus($archivID, $varID, $loggingStatus);
                    if ($loggingStatus) {
                        AC_SetAggregationType($archivID, $varID, $aggregationType);
                        AC_SetCounterIgnoreZeros($archivID, $varID, $ignoreZeros);
                        if ($reAggregate) {
                            $this->SendDebug(__FUNCTION__, 're-aggregate variable ' . $varID, 0);
                            AC_ReAggregateVariable($archivID, $varID);
                        }
                    }
                }
            }

            $objList = [];
            $this->findVariables($this->InstanceID, $objList);
            foreach ($objList as $obj) {
                $ident = $obj['ObjectIdent'];
                if (in_array($ident, $varList) == false) {
                    $this->SendDebug(__FUNCTION__, 'unregister variable: ident=' . $ident, 0);
                    $this->UnregisterVariable($ident);
                }
            }
        }

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainStatus(IS_INACTIVE);
            return;
        }

        foreach ($varIDs as $varID) {
            if (IPS_VariableExists($varID)) {
                $this->RegisterMessage($varID, VM_UPDATE);
            }
        }

        $this->MaintainStatus(IS_ACTIVE);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $destination = $this->GetValue('Destination');
            if ($destination != '' && $destination != self::$null_destination) {
                $variableData = $this->GetVariableData();
                $this->SendDebug(__FUNCTION__, 'destination=' . $destination, 0);
                if (isset($variableData[$destination]) == false) {
                    $this->ChangeDestination($destination);
                }
            }
        }
    }

    private function GetFormElements()
    {
        $formElements = $this->GetCommonFormElements('Variablen partitioning');

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance'
        ];

        $formElements[] = [
            'name'    => 'source_varID',
            'type'    => 'SelectVariable',
            'width'   => '500px',
            'caption' => 'Source variable',
        ];

        $add_id = 0;
        $destinations = $this->GetDestinations();
        foreach ($destinations as $destination) {
            if (isset($destination['id']) && $destination['id'] > $add_id) {
                $add_id = $destination['id'];
            }
        }
        $add_id++;

        $formElements[] = [
            'name'    => 'destinations',
            'type'    => 'List',
            'add'     => true,
            'delete'  => true,
            'columns' => [
                [
                    'name'    => 'id',
                    'add'     => $add_id,
                    'edit'    => [
                        'type'    => 'NumberSpinner',
                        'enabled' => false,
                    ],
                    'width'   => '50px',
                    'caption' => 'ID',
                ],
                [
                    'name'    => 'name',
                    'add'     => '',
                    'edit'    => [
                        'type' => 'ValidationTextBox',
                    ],
                    'width'   => 'auto',
                    'caption' => 'Name',
                ],
                [
                    'name'    => 'subtotal',
                    'add'     => false,
                    'edit'    => [
                        'type' => 'CheckBox',
                    ],
                    'width'   => '200px',
                    'caption' => 'Subtotal',
                ],
                [
                    'name'    => 'inactive',
                    'add'     => false,
                    'edit'    => [
                        'type' => 'CheckBox',
                    ],
                    'width'   => '100px',
                    'caption' => 'inactive',
                ],
            ],
            'onAdd'   => 'IPS_RequestAction(' . $this->InstanceID . ', "Destinations_IncrId", json_encode($destinations));',
            'caption' => 'Destinations',
        ];
        $formElements[] = [
            'type'    => 'Label',
            'caption' => 'The settings of the source variable are transferred to the target variables',
        ];

        $formElements[] = $this->GetPresentationFormItem();

        $formElements = array_merge($formElements, $this->GetLoggingDebugFormElements());

        return $formElements;
    }

    private function GetFormActions()
    {
        $formActions = [];

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            $formActions[] = $this->GetCompleteUpdateFormAction();

            $formActions[] = $this->GetInformationFormItem();
            $formActions[] = $this->GetReferencesFormAction();

            return $formActions;
        }

        $destination_options = [];
        $destinations = $this->GetDestinations();
        foreach ($destinations as $destination) {
            if ($destination['inactive'] ?? false) {
                continue;
            }
            $destination_options[] = [
                'value'   => $destination['id'],
                'caption' => $destination['name'],
            ];
        }

        $archivID = ((array) IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}'))[0];
        $avars = AC_GetAggregationVariables($archivID, false);

        $variableData = $this->GetVariableData();
        $offsetValues = [];
        foreach ($variableData as $dest => $val) {
            @$varID = $this->GetIDForIdent(self::$ident_var_pfx . $dest);
            $firstTime = 0;
            $lastTime = 0;
            $recordCount = 0;
            foreach ($avars as $avar) {
                if ($avar['VariableID'] == $varID) {
                    $firstTime = $avar['FirstTime'];
                    $lastTime = $avar['LastTime'];
                    $recordCount = $avar['RecordCount'];
                    break;
                }
            }

            $offsetValues[] = [
                'destination'  => $dest,
                'src_value'    => $val['src_value'],
                'updated'      => ($val['updated'] ? date('d.m.Y H:i:s', $val['updated']) : '-'),
                'offset'       => ($val['offset'] ?? ''),
                'firstTime'    => ($firstTime ? date('d.m.Y H:i:s', $firstTime) : '-'),
                'lastTime'     => ($lastTime ? date('d.m.Y H:i:s', $lastTime) : '-'),
                'recordCount'  => $recordCount,
            ];
        }
        $this->SendDebug(__FUNCTION__, 'offsetValues=' . print_r($offsetValues, true), 0);

        $variableType = $this->ReadAttributeInteger('variableType');
        switch ($variableType) {
            case VARIABLETYPE_INTEGER:
            case VARIABLETYPE_FLOAT:
                $formActions[] = [
                    'type'    => 'RowLayout',
                    'items'   => [
                        [
                            'type'      => 'Button',
                            'caption'   => 'Build subtotal',
                            'onClick'   => $this->GetModulePrefix() . '_SubtotalBuild($id);'
                        ],
                        [
                            'type'      => 'Button',
                            'caption'   => 'Initialize subtotal',
                            'onClick'   => $this->GetModulePrefix() . '_SubtotalInitialize($id);'
                        ],
                    ],
                ];
                break;
        }

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Expert area',
            'expanded'  => false,
            'items'     => [
                [
                    'type'     => 'List',
                    'add'      => false,
                    'delete'   => false,
                    'columns'  => [
                        [
                            'name'     => 'destination',
                            'width'    => 'auto',
                            'caption'  => 'Destination',
                        ],
                        [
                            'name'     => 'src_value',
                            'width'    => '200px',
                            'caption'  => 'Initial source value',
                        ],
                        [
                            'name'     => 'updated',
                            'width'    => '250px',
                            'caption'  => 'Initial source timestamp',
                        ],
                        [
                            'name'     => 'offset',
                            'width'    => '200px',
                            'caption'  => 'Offset from source',
                        ],
                        [
                            'name'     => 'firstTime',
                            'width'    => '200px',
                            'caption'  => 'First destination value',
                        ],
                        [
                            'name'     => 'lastTime',
                            'width'    => '200px',
                            'caption'  => 'Last destination value',
                        ],
                        [
                            'name'     => 'recordCount',
                            'width'    => '100px',
                            'caption'  => 'Count',
                        ],
                    ],
                    'rowCount' => $this->FormRowCount($offsetValues),
                    'values'   => $offsetValues,
                    'caption'  => 'Variable data',
                ],
                [
                    'type'    => 'RowLayout',
                    'items'   => [
                        [
                            'type'    => 'Select',
                            'options' => $destination_options,
                            'name'    => 'destination',
                            'caption' => 'Destination'
                        ],
                        [
                            'type'    => 'SelectDateTime',
                            'name'    => 'start_tm',
                            'caption' => 'Start time'
                        ],
                        [
                            'type'    => 'SelectDateTime',
                            'name'    => 'end_tm',
                            'caption' => 'End time'
                        ],
                        [
                            'type'    => 'Button',
                            'caption' => '(Re-)partioning archive data from the source variable',
                            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "RepartioningVariable", json_encode(["destination" => $destination, "start_tm" => $start_tm, "end_tm" => $end_tm]));',
                            'confirm' => 'This deletes all archive values of the destination variable and re-creates them from the source variable for the selected period',
                        ],
                    ],
                ],
                $this->GetInstallVarProfilesFormItem(),
            ],
        ];

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Test area',
            'expanded'  => false,
            'items'     => [
                [
                    'type'    => 'TestCenter',
                ],
            ]
        ];

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    private function ChangeDestination($destination)
    {
        if ($destination == '' || $destination == self::$null_destination) {
            $this->SendDebug(__FUNCTION__, 'destination is not set', 0);
            return true;
        }

        $ident = self::$ident_var_pfx . $destination;
        if (@$this->GetIDForIdent($ident) == false) {
            $this->SendDebug(__FUNCTION__, 'missing destination variable "' . $ident . '"', 0);
            return false;
        }

        $source_varID = $this->ReadPropertyInteger('source_varID');
        if (IPS_VariableExists($source_varID) == false) {
            $this->SendDebug(__FUNCTION__, 'missing source variable', 0);
            return false;
        }

        $variableData = $this->GetVariableData();
        if ($this->GetValue('Destination') == $destination && isset($variableData[$destination])) {
            $this->SendDebug(__FUNCTION__, 'destination "' . $destination . '" keep unchanged', 0);
            return false;
        }

        $this->SendDebug(__FUNCTION__, 'old offset=' . print_r($variableData, true), 0);

        $var = IPS_GetVariable($source_varID);
        $srcValue = GetValue($source_varID);

        $dstValue = $this->GetValue($ident);

        $e = [
            'src_value' => $srcValue,
            'updated'   => $var['VariableUpdated'],
        ];

        $aggregationType = $this->ReadAttributeInteger('aggregationType');
        if ($aggregationType == 1 /* Zähler */) {
            $variableType = $this->ReadAttributeInteger('variableType');
            switch ($variableType) {
                case VARIABLETYPE_INTEGER:
                    $e['offset'] = (int) $srcValue - (int) $dstValue;
                    break;
                case VARIABLETYPE_FLOAT:
                    $e['offset'] = (float) $srcValue - (float) $dstValue;
                    break;
            }
        }

        $variableData[$destination] = $e;
        $this->SendDebug(__FUNCTION__, 'new offset=' . print_r($variableData, true), 0);
        $this->WriteAttributeString('variableData', json_encode($variableData));

        return true;
    }

    private function LocalRequestAction($ident, $value)
    {
        $r = true;
        switch ($ident) {
            case 'RepartioningVariable':
                $this->RepartioningVariable($value);
                break;
            case 'Destinations_IncrId':
                $cur_destination = @json_decode($value, true);
                $this->SendDebug(__FUNCTION__, 'cur_destination=' . print_r($cur_destination, true), 0);
                if (is_array($cur_destination) == false || isset($cur_destination['id']) == false) {
                    break;
                }
                $form = @json_decode($this->GetConfigurationForm(), true);
                if ($form == false) {
                    break;
                }
                foreach ($form['elements'] as $elem) {
                    if (isset($elem['name']) && $elem['name'] == 'destinations') {
                        $columns = (array) $elem['columns'];
                        $this->SendDebug(__FUNCTION__, 'columns=' . print_r($columns, true), 0);
                        for ($i = 0; $i < count($columns); $i++) {
                            $this->SendDebug(__FUNCTION__, 'column=' . print_r($columns[$i], true), 0);
                            if ($columns[$i]['name'] == 'id') {
                                $columns[$i]['add'] = $cur_destination['id'] + 1;
                                $this->UpdateFormField('destinations', 'columns', json_encode($columns));
                                $this->SendDebug(__FUNCTION__, 'columns=' . print_r($columns, true), 0);
                                break;
                            }
                        }
                    }
                }
                break;
            default:
                $r = false;
                break;
        }
        return $r;
    }

    public function RequestAction(string $ident, mixed $value): void
    {
        if ($this->LocalRequestAction($ident, $value)) {
            return;
        }
        if ($this->CommonRequestAction($ident, $value)) {
            return;
        }

        if ($this->GetStatus() == IS_INACTIVE) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $this->SendDebug(__FUNCTION__, 'ident=' . $ident . ', value=' . $value, 0);

        $r = false;
        switch ($ident) {
            case 'Destination':
                if ($value != self::$null_destination && $this->IsActiveDestination($value) == false) {
                    $this->SendDebug(__FUNCTION__, 'unknown or inactive destination "' . $value . '"', 0);
                    break;
                }
                $r = $this->ChangeDestination($value);
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident, 0);
                break;
        }
        if ($r) {
            $this->SetValue($ident, $value);
        }
    }

    private function UpdateVariable($value, $oldValue, $changed)
    {
        $this->SendDebug(__FUNCTION__, 'value=' . $value . ', oldValue=' . $oldValue . ', changed=' . $this->bool2str($changed), 0);

        if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to lock sempahore ' . $this->SemaphoreID, 0);
            return;
        }

        if ($changed) {
            $destination = $this->GetValue('Destination');
            if ($destination != '' && $destination != self::$null_destination) {
                $ident = self::$ident_var_pfx . $destination;
                $aggregationType = $this->ReadAttributeInteger('aggregationType');
                if ($aggregationType == 1 /* Zähler */) {
                    $variableData = $this->GetVariableData();
                    $variableType = $this->ReadAttributeInteger('variableType');
                    switch ($variableType) {
                        case VARIABLETYPE_INTEGER:
                            $offset = (int) ($variableData[$destination]['offset'] ?? 0);
                            if ($offset) {
                                $value = (int) $value - (int) $offset;
                                $this->SendDebug(__FUNCTION__, 'calc value: offset=' . $offset . ' => new value=' . $value, 0);
                            } else {
                                $diff = (int) $value - (int) $oldValue;
                                $value = (int) $this->GetValue($ident) + $diff;
                                $this->SendDebug(__FUNCTION__, 'calc value: diff=' . $diff . ' => new value=' . $value, 0);
                            }
                            break;
                        case VARIABLETYPE_FLOAT:
                            $offset = (float) ($variableData[$destination]['offset'] ?? 0);
                            if ($offset) {
                                $value = (float) $value - (float) $offset;
                                $this->SendDebug(__FUNCTION__, 'calc value: offset=' . $offset . ' => new value=' . $value, 0);
                            } else {
                                $diff = (float) $value - (float) $oldValue;
                                $value = (float) $this->GetValue($ident) + $diff;
                                $this->SendDebug(__FUNCTION__, 'calc value: diff=' . $diff . ' => new value=' . $value, 0);
                            }
                            break;
                    }
                }
                $this->SetValue($ident, $value);
                $this->SendDebug(__FUNCTION__, 'change variable "' . $ident . '", set value to ' . $value, 0);
            } else {
                $this->SendDebug(__FUNCTION__, 'no destination selected', 0);
            }
        }

        IPS_SemaphoreLeave($this->SemaphoreID);
    }

    private function cmp_val($a, $b)
    {
        return ($a['TimeStamp'] < $b['TimeStamp']) ? -1 : 1;
    }

    private function RepartioningVariable($args)
    {
        $this->SendDebug(__FUNCTION__, 'args=' . $args, 0);
        $jargs = @json_decode($args, true);
        if ($jargs == false) {
            $this->SendDebug(__FUNCTION__, 'invalid args', 0);
            return;
        }

        $destination = $jargs['destination'];

        $now = time();

        $start_tm = json_decode($jargs['start_tm'], true);
        if ($start_tm['year'] > 0) {
            $start_ts = mktime($start_tm['hour'], $start_tm['minute'], $start_tm['second'], $start_tm['month'], $start_tm['day'], $start_tm['year']);
        } else {
            $start_ts = 0;
        }

        $end_tm = json_decode($jargs['end_tm'], true);
        if ($end_tm['year'] > 0) {
            $end_ts = mktime($end_tm['hour'], $end_tm['minute'], $end_tm['second'], $end_tm['month'], $end_tm['day'], $end_tm['year']);
        } else {
            $end_ts = $now;
        }

        $startS = $start_ts ? date('d.m.Y H:i:s', $start_ts) : '-';
        $endS = $end_ts ? date('d.m.Y H:i:s', $end_ts) : '-';
        $this->SendDebug(__FUNCTION__, 'destination=' . $destination . ', start=' . $startS . ', end=' . $endS, 0);

        $archivID = ((array) IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}'))[0];

        $msg = '';

        $do = true;

        if ($do) {
            $varID_src = $this->ReadPropertyInteger('source_varID');
            if (IPS_VariableExists($varID_src) == false) {
                $s = 'no source variable';
                $this->SendDebug(__FUNCTION__, $s, 0);
                $msg .= $s;
                $do = false;
            }
            $this->SendDebug(__FUNCTION__, 'source variable has id ' . $varID_src, 0);
        }
        if ($do) {
            if (AC_GetLoggingStatus($archivID, $varID_src) == false) {
                $s = 'source variable isn\'t logged';
                $this->SendDebug(__FUNCTION__, $s, 0);
                $msg .= $s;
                $do = false;
            }
        }

        if ($do) {
            $ident_dst = self::$ident_var_pfx . $destination;
            @$varID_dst = $this->GetIDForIdent($ident_dst);
            if ($varID_dst == false) {
                $s = 'missing destination variable "' . $ident_dst . '"';
                $this->SendDebug(__FUNCTION__, $s, 0);
                $msg .= $s;
                $do = false;
            }
            $this->SendDebug(__FUNCTION__, 'destination variable "' . $ident_dst . '" has id ' . $varID_dst, 0);
        }
        if ($do) {
            if ($start_ts == 0) {
                // ohne Startzeit ab dem ersten Archivwert der Quelle (statt ab 1970)
                $avars = AC_GetAggregationVariables($archivID, false);
                foreach ($avars as $avar) {
                    if ($avar['VariableID'] == $varID_src) {
                        $start_ts = (int) $avar['FirstTime'];
                        break;
                    }
                }
                $this->SendDebug(__FUNCTION__, 'start from first archive value of source: ' . ($start_ts ? date('d.m.Y H:i:s', $start_ts) : '-'), 0);
            }

            $aggregationType = $this->ReadAttributeInteger('aggregationType');
            $variableType = $this->ReadAttributeInteger('variableType');
            $isCounter = $aggregationType == 1 /* Zähler */ && in_array($variableType, [VARIABLETYPE_INTEGER, VARIABLETYPE_FLOAT]);

            $this->SendDebug(__FUNCTION__, 'delete all archive values from destination variable "' . $ident_dst . '"', 0);
            $old_num = AC_DeleteVariableData($archivID, $varID_dst, 0, time());
            $msg .= 'deleted all (' . $old_num . ') from destination variable "' . $ident_dst . '"' . PHP_EOL;

            $dst_vals = [];
            for ($start = $start_ts; $start <= $end_ts; $start = $end + 1) {
                $end = min($start + (24 * 60 * 60 * 30) - 1, $end_ts);

                // AC_GetLoggedValues() liefert max. 10000 Werte (neueste zuerst), daher ggf. seitenweise nachladen
                $chunk_end = $end;
                while (true) {
                    $src_vals = AC_GetLoggedValues($archivID, $varID_src, $start, $chunk_end, 0);
                    foreach ($src_vals as $val) {
                        $dst_vals[] = [
                            'TimeStamp' => $val['TimeStamp'],
                            'Value'     => $val['Value'],
                        ];
                    }
                    $n = count($src_vals);
                    $this->SendDebug(__FUNCTION__, 'start=' . date('d.m.Y H:i:s', $start) . ', end=' . date('d.m.Y H:i:s', $chunk_end) . ', count=' . $n, 0);
                    if ($n < self::$ac_limit) {
                        break;
                    }
                    $chunk_end = $src_vals[$n - 1]['TimeStamp'] - 1;
                    if ($chunk_end < $start) {
                        break;
                    }
                }
            }
            $dst_num = count($dst_vals);
            if ($dst_num > 0) {
                usort($dst_vals, [__CLASS__, 'cmp_val']);
                $start_value = $dst_vals[0]['Value'];
                $start_updated = $dst_vals[0]['TimeStamp'];
                if ($isCounter) {
                    // Zähler: das Ziel beginnt bei 0
                    for ($i = 0; $i < $dst_num; $i++) {
                        $dst_vals[$i]['Value'] -= $start_value;
                    }
                }
                $last_value = $dst_vals[$dst_num - 1]['Value'];
            } else {
                $start_value = GetValue($varID_src);
                $start_updated = $now;
                $last_value = $isCounter ? 0 : $start_value;
            }

            // aktueller Wert des Ziels: ist es das ausgewählte Ziel, folgt es der Quelle, sonst bleibt es beim letzten Archivwert
            if ($this->GetValue('Destination') == $destination) {
                $end_value = $isCounter ? GetValue($varID_src) - $start_value : GetValue($varID_src);
            } else {
                $end_value = $last_value;
            }
            if ($variableType == VARIABLETYPE_INTEGER) {
                $end_value = (int) $end_value;
            } elseif ($variableType == VARIABLETYPE_FLOAT) {
                $end_value = (float) $end_value;
            }

            $this->SendDebug(__FUNCTION__, 'add ' . $dst_num . ' values, start_value=' . $start_value . ', isCounter=' . $this->bool2str($isCounter) . ', end_value=' . $end_value, 0);
            if (AC_AddLoggedValues($archivID, $varID_dst, $dst_vals) == false) {
                $s = 'add ' . $dst_num . ' values to destination variable "' . $ident_dst . '" failed';
                $this->SendDebug(__FUNCTION__, $s, 0);
                $msg .= $s;
                $do = false;
            }

            $variableData = $this->GetVariableData();
            $e = [
                'src_value' => $start_value,
                'updated'   => $start_updated
            ];
            if ($isCounter) {
                $e['offset'] = $variableType == VARIABLETYPE_INTEGER ? (int) $start_value : (float) $start_value;
            }

            $variableData[$destination] = $e;
            $this->SendDebug(__FUNCTION__, 'new offset=' . print_r($variableData, true), 0);
            $this->WriteAttributeString('variableData', json_encode($variableData));
        }

        if ($do) {
            $msg .= 'added ' . $dst_num . ' values to destination variable "' . $ident_dst . '"' . PHP_EOL;

            $this->SendDebug(__FUNCTION__, 're-aggregate variable', 0);
            if (AC_ReAggregateVariable($archivID, $varID_dst) == false) {
                $s = 're-aggregate destination variable "' . $ident_dst . '" failed';
                $this->SendDebug(__FUNCTION__, $s, 0);
                $msg .= $s;
                $do = false;
            }
        }

        if ($do) {
            $this->SendDebug(__FUNCTION__, 'set value from destination variable "' . $ident_dst . '"', 0);
            $this->SetValue($ident_dst, $end_value);

            $msg .= 'destination variable "' . $ident_dst . '" re-aggregated' . PHP_EOL;
        }

        $this->PopupMessage($msg);
    }

    private function findVariables($objID, &$objList)
    {
        $chldIDs = IPS_GetChildrenIDs($objID);
        foreach ($chldIDs as $chldID) {
            $obj = IPS_GetObject($chldID);
            switch ($obj['ObjectType']) {
                case OBJECTTYPE_VARIABLE:
                    if (preg_match('#^' . self::$ident_var_pfx . '#', $obj['ObjectIdent'], $r)) {
                        $objList[] = $obj;
                    }
                    if (preg_match('#^' . self::$ident_sub_pfx . '#', $obj['ObjectIdent'], $r)) {
                        $objList[] = $obj;
                    }
                    break;
                case OBJECTTYPE_CATEGORY:
                    $this->findVariables($chldID, $objList);
                    break;
                default:
                    break;
            }
        }
    }

    public function SubtotalInitialize(): void
    {
        $destination = $this->GetValue('Destination');
        if ($destination != '' && $destination != self::$null_destination) {
            $variableType = $this->ReadAttributeInteger('variableType');
            switch ($variableType) {
                case VARIABLETYPE_INTEGER:
                case VARIABLETYPE_FLOAT:
                    $variableData = $this->GetVariableData();
                    if (isset($variableData[$destination]) == false) {
                        $this->ChangeDestination($destination);
                        $variableData = $this->GetVariableData();
                    }
                    $ident = self::$ident_var_pfx . $destination;
                    $cur_value = $this->GetValue($ident);
                    $variableData[$destination]['subtotal'] = $cur_value;
                    $this->WriteAttributeString('variableData', json_encode($variableData));

                    $this->SendDebug(__FUNCTION__, 'initialize subtotal=' . $cur_value, 0);
                    break;
                default:
                    $this->SendDebug(__FUNCTION__, 'only supported with numeric variabletypes', 0);
                    break;
            }
        }
    }

    public function SubtotalBuild(): void
    {
        $destination = $this->GetValue('Destination');
        if ($destination != '' && $destination != self::$null_destination) {
            $variableType = $this->ReadAttributeInteger('variableType');
            switch ($variableType) {
                case VARIABLETYPE_INTEGER:
                case VARIABLETYPE_FLOAT:
                    $variableData = $this->GetVariableData();
                    if (isset($variableData[$destination]) == false) {
                        $this->ChangeDestination($destination);
                        $variableData = $this->GetVariableData();
                    }
                    $sub_value = $variableData[$destination]['subtotal'] ?? 0;
                    $ident = self::$ident_var_pfx . $destination;
                    $cur_value = $this->GetValue($ident);
                    $variableData[$destination]['subtotal'] = $cur_value;
                    $this->WriteAttributeString('variableData', json_encode($variableData));

                    $ident = self::$ident_sub_pfx . $destination;
                    $new_value = $this->GetValue($ident) + ($cur_value - $sub_value);
                    $this->SetValue($ident, $new_value);

                    $this->SendDebug(__FUNCTION__, 'subtotal=' . $sub_value . '/' . $cur_value . ', new_value=' . $new_value, 0);
                    break;
                default:
                    $this->SendDebug(__FUNCTION__, 'only supported with numeric variabletypes', 0);
                    break;
            }
        }
    }
}
