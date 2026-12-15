<?php

declare(strict_types=1);

trait VariablenPartitioningLocalLib
{
    private function GetFormStatus()
    {
        $formStatus = $this->GetCommonFormStatus();

        return $formStatus;
    }

    public static $STATUS_INVALID = 0;
    public static $STATUS_VALID = 1;
    public static $STATUS_RETRYABLE = 2;

    private function CheckStatus()
    {
        switch ($this->GetStatus()) {
            case IS_ACTIVE:
                $class = self::$STATUS_VALID;
                break;
            default:
                $class = self::$STATUS_INVALID;
                break;
        }

        return $class;
    }

    private function InstallVarProfiles(bool $reInstall = false)
    {
        if ($reInstall) {
            $this->SendDebug(__FUNCTION__, 'reInstall=' . $this->bool2str($reInstall), 0);
            // keine Profile des Moduls; „Variablenprofile erneut einrichten“ betrifft das Profil der Instanz
            $this->InstallInstanceVarProfiles();
        }
    }

    // Variablenprofil der Instanz für die Auswahl des Ziels
    private function DestinationsVarProfile()
    {
        return $this->GetModulePrefix() . '_' . $this->InstanceID . '.Destinations';
    }

    private function DestinationAssociations()
    {
        $associations = [
            [
                'Wert'  => self::$null_destination,
                'Name'  => $this->Translate('no selection'),
                'Farbe' => 0x595959,
            ],
        ];
        foreach ($this->GetDestinations() as $destination) {
            if ($destination['inactive'] ?? false) {
                continue;
            }
            $associations[] = [
                'Wert'  => $destination['id'],
                'Name'  => $destination['name'],
                'Farbe' => 0xFFFF00,
            ];
        }
        return $associations;
    }

    private function InstanceVarProfileNames()
    {
        return [
            $this->DestinationsVarProfile(),
        ];
    }

    private function InstallInstanceVarProfiles()
    {
        $associations = $this->DestinationAssociations();
        $this->SendDebug(__FUNCTION__, 'associations=' . print_r($associations, true), 0);
        $this->CreateVarProfile($this->DestinationsVarProfile(), VARIABLETYPE_STRING, '', 0, 0, 0, 0, '', $associations, true);
    }

    // Darstellung statt Variablenprofil (aufgerufen von CommonMaintainVariable(), nur wenn Darstellungen gewählt sind)
    private function ModuleMaintainVariable(string $ident, string $profile, bool $withAction)
    {
        if ($profile != $this->DestinationsVarProfile()) {
            return null;
        }
        // Zielvariable ist ein String: Werte der Auswahl als String (die Kennung der Ziele ist numerisch)
        $associations = $this->DestinationAssociations();
        foreach ($associations as $i => $a) {
            $associations[$i]['Wert'] = (string) $a['Wert'];
        }
        $def = [
            'varType'      => VARIABLETYPE_STRING,
            'associations' => $associations,
        ];
        return $this->VarProfile2Presentation($def, $withAction);
    }
}
