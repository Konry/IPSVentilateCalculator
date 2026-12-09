<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/VentilateMath.php';

class VentilateCalculator extends IPSModule
{
    public function Create()
    {
        //Never delete this line!
        parent::Create();

        //Source variables
        $this->RegisterPropertyInteger('InnerTemperatureId', 0);
        $this->RegisterPropertyInteger('InnerHumidityId', 0);
        $this->RegisterPropertyInteger('InnerCo2Id', 0);
        $this->RegisterPropertyInteger('OuterTemperatureId', 0);
        $this->RegisterPropertyInteger('OuterHumidityId', 0);

        //Ventilation scale (0 - 100)
        $this->RegisterPropertyBoolean('RelativeHumidityMode', false);
        $this->RegisterPropertyFloat('RelativeHumidityYellowRange', 60);
        $this->RegisterPropertyFloat('RelativeHumidityRedRange', 70);

        $this->RegisterPropertyBoolean('CO2Mode', false);
        $this->RegisterPropertyInteger('CO2YellowLevel', 1200);
        $this->RegisterPropertyInteger('CO2RedLevel', 2000);

        //Fan control
        $this->RegisterPropertyBoolean('FanMode', false);
        $this->RegisterPropertyFloat('FanUpperHumidity', 60);
        $this->RegisterPropertyFloat('FanLowerHumidity', 45);
        $this->RegisterPropertyFloat('FanMinDifference', 1);

        //Sensor values older than this are ignored (minutes, 0 = never)
        $this->RegisterPropertyInteger('MaxSensorAge', 180);

        $this->RegisterPropertyInteger('CheckInterval', 15);

        //Timer, started in ApplyChanges when the instance is active
        $this->RegisterTimer('CheckTimer', 0, 'VC_TimerDone($_IPS[\'TARGET\']);');

        if (!IPS_VariableProfileExists('VC.Ventilate')) {
            IPS_CreateVariableProfile('VC.Ventilate', 0);
            IPS_SetVariableProfileAssociation('VC.Ventilate', 0, $this->Translate('No ventilation'), 'NoVentilation', -1);
            IPS_SetVariableProfileAssociation('VC.Ventilate', 1, $this->Translate('Ventilation'), 'Ventilation', -1);
        }

        //Updating legacy profiles to also beeing associative
        IPS_SetVariableProfileValues('VC.Ventilate', 0, 0, 0);

        if (!IPS_VariableProfileExists('VC.AbsoluteHumidity')) {
            IPS_CreateVariableProfile('VC.AbsoluteHumidity', 2);
            IPS_SetVariableProfileDigits('VC.AbsoluteHumidity', 1);
            IPS_SetVariableProfileText('VC.AbsoluteHumidity', '', ' g/m3');
        }

        if (!IPS_VariableProfileExists('VC.FanStatus')) {
            IPS_CreateVariableProfile('VC.FanStatus', 1);
            IPS_SetVariableProfileAssociation('VC.FanStatus', VentilateMath::STATUS_IDLE, $this->Translate('Idle'), '', -1);
            IPS_SetVariableProfileAssociation('VC.FanStatus', VentilateMath::STATUS_RUNNING, $this->Translate('Fan running'), '', -1);
            IPS_SetVariableProfileAssociation('VC.FanStatus', VentilateMath::STATUS_OUTSIDE_NOT_DRIER, $this->Translate('Outside air not dry enough'), '', -1);
            IPS_SetVariableProfileAssociation('VC.FanStatus', VentilateMath::STATUS_TOO_DRY, $this->Translate('Below lower limit'), '', -1);
            IPS_SetVariableProfileAssociation('VC.FanStatus', VentilateMath::STATUS_NO_DATA, $this->Translate('No valid sensor data'), '', -1);
        }

        $this->RegisterVariableBoolean('Ventilate', $this->Translate('Ventilate'), 'VC.Ventilate');
        $this->RegisterVariableFloat('VentilationScale', $this->Translate('VentilationScale'), '~Valve.F');
        $this->RegisterVariableBoolean('Active', $this->Translate('Active'), '~Switch');
        $this->EnableAction('Active');
    }

    public function Destroy()
    {
        //Never delete this line!
        parent::Destroy();
    }

    public function ApplyChanges()
    {
        //Never delete this line!
        parent::ApplyChanges();

        $this->MaintainVariable('AbsoluteHumidityInner', $this->Translate('Absolute humidity inner'), VARIABLETYPE_FLOAT, 'VC.AbsoluteHumidity', 10, true);
        $this->MaintainVariable('AbsoluteHumidityOuter', $this->Translate('Absolute humidity outer'), VARIABLETYPE_FLOAT, 'VC.AbsoluteHumidity', 11, true);
        $this->MaintainVariable('AbsoluteHumidityDifference', $this->Translate('Absolute humidity difference'), VARIABLETYPE_FLOAT, 'VC.AbsoluteHumidity', 12, true);

        $fanMode = $this->ReadPropertyBoolean('FanMode');
        $this->MaintainVariable('Fan', $this->Translate('Fan'), VARIABLETYPE_BOOLEAN, '~Switch', 20, $fanMode);
        $this->MaintainVariable('FanStatus', $this->Translate('Fan status'), VARIABLETYPE_INTEGER, 'VC.FanStatus', 21, $fanMode);

        $this->UpdateTimer();
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'Active':
                $this->SetActive((bool) $Value);
                break;

            default:
                throw new Exception('Invalid Ident');
        }
    }

    public function TimerDone()
    {
        $innerTemperature = $this->ReadSensor('InnerTemperatureId');
        $innerHumidity = $this->ReadSensor('InnerHumidityId');
        $outerTemperature = $this->ReadSensor('OuterTemperatureId');
        $outerHumidity = $this->ReadSensor('OuterHumidityId');

        if ($innerTemperature === null || $innerHumidity === null || $outerTemperature === null || $outerHumidity === null
            || !VentilateMath::IsPlausible($innerTemperature, $innerHumidity)
            || !VentilateMath::IsPlausible($outerTemperature, $outerHumidity)) {
            $this->SendDebug('TimerDone', 'Sensor data missing, outdated or implausible, fan off', 0);
            $this->SetIfChanged('Ventilate', false);
            $this->SetIfChanged('VentilationScale', 0.0);
            $this->UpdateFan(false, VentilateMath::STATUS_NO_DATA);
            return;
        }

        $innerHumidity = min($innerHumidity, 100.0);
        $outerHumidity = min($outerHumidity, 100.0);

        $innerAbsolute = round(VentilateMath::AbsoluteHumidity($innerTemperature, $innerHumidity), 2);
        $outerAbsolute = round(VentilateMath::AbsoluteHumidity($outerTemperature, $outerHumidity), 2);
        $this->SetIfChanged('AbsoluteHumidityInner', $innerAbsolute);
        $this->SetIfChanged('AbsoluteHumidityOuter', $outerAbsolute);
        $this->SetIfChanged('AbsoluteHumidityDifference', round($innerAbsolute - $outerAbsolute, 2));

        $ventilate = $outerAbsolute < $innerAbsolute;
        $this->SetIfChanged('Ventilate', $ventilate);
        $this->SendDebug('TimerDone', 'Absolute humidity inner ' . $innerAbsolute . ', outer ' . $outerAbsolute . ', ventilate ' . ($ventilate ? 'yes' : 'no'), 0);

        $scale = max($this->CalculateVentilationScaleCo2(), $this->CalculateVentilationScaleHumidity($innerHumidity));
        $this->SetIfChanged('VentilationScale', ($ventilate && $scale >= 0) ? (float) $scale : 0.0);

        if ($this->ReadPropertyBoolean('FanMode')) {
            $this->CalculateFan($innerHumidity, $innerAbsolute, $outerAbsolute);
        }
    }

    private function CalculateFan(float $innerHumidity, float $innerAbsolute, float $outerAbsolute): void
    {
        $upper = $this->ReadPropertyFloat('FanUpperHumidity');
        $lower = $this->ReadPropertyFloat('FanLowerHumidity');
        if ($lower >= $upper) {
            $this->SendDebug('CalculateFan', 'Lower limit must be below the upper limit, fan off', 0);
            $this->UpdateFan(false, VentilateMath::STATUS_NO_DATA);
            return;
        }
        if (!$this->GetValue('Active')) {
            return;
        }

        [$fan, $status] = VentilateMath::FanDecision(
            (bool) $this->GetValue('Fan'),
            $innerHumidity,
            $innerAbsolute,
            $outerAbsolute,
            $upper,
            $lower,
            $this->ReadPropertyFloat('FanMinDifference')
        );
        $this->SendDebug('CalculateFan', 'Inner humidity ' . $innerHumidity . ' %, fan ' . ($fan ? 'on' : 'off') . ', status ' . $status, 0);
        $this->UpdateFan($fan, $status);
    }

    private function UpdateFan(bool $fan, int $status): void
    {
        if (!$this->ReadPropertyBoolean('FanMode')) {
            return;
        }
        $this->SetIfChanged('Fan', $fan);
        $this->SetIfChanged('FanStatus', $status);
    }

    private function CalculateVentilationScaleCo2(): float
    {
        if (!$this->ReadPropertyBoolean('CO2Mode')) {
            return -1;
        }
        $co2 = $this->ReadSensor('InnerCo2Id');
        if ($co2 === null) {
            return -1;
        }
        return VentilateMath::Scale($co2, (float) $this->ReadPropertyInteger('CO2YellowLevel'), (float) $this->ReadPropertyInteger('CO2RedLevel'));
    }

    private function CalculateVentilationScaleHumidity(float $innerHumidity): float
    {
        if (!$this->ReadPropertyBoolean('RelativeHumidityMode')) {
            return -1;
        }
        return VentilateMath::Scale($innerHumidity, $this->ReadPropertyFloat('RelativeHumidityYellowRange'), $this->ReadPropertyFloat('RelativeHumidityRedRange'));
    }

    /**
     * Value of a source variable, null if it is missing, not numeric or too old.
     */
    private function ReadSensor(string $property): ?float
    {
        $id = $this->ReadPropertyInteger($property);
        if ($id <= 0 || !IPS_VariableExists($id)) {
            return null;
        }
        $maxAge = $this->ReadPropertyInteger('MaxSensorAge');
        if ($maxAge > 0 && (time() - IPS_GetVariable($id)['VariableUpdated']) > $maxAge * 60) {
            return null;
        }
        $value = GetValue($id);
        return is_numeric($value) ? (float) $value : null;
    }

    private function SetIfChanged(string $ident, $value): void
    {
        if ($this->GetValue($ident) !== $value) {
            $this->SetValue($ident, $value);
        }
    }

    private function SetActive(bool $active): void
    {
        $this->SetValue('Active', $active);
        $this->UpdateTimer();

        if ($active) {
            $this->SendDebug('SetActive', 'Enabled', 0);
        } else {
            $this->SendDebug('SetActive', 'Disabled, fan off', 0);
            $this->UpdateFan(false, VentilateMath::STATUS_IDLE);
        }
    }

    private function UpdateTimer(): void
    {
        $interval = 0;
        if ($this->GetValue('Active')) {
            $interval = max(1, $this->ReadPropertyInteger('CheckInterval')) * 1000;
        }
        $this->SetTimerInterval('CheckTimer', $interval);
        $this->SendDebug('UpdateTimer', 'Timer interval ' . $interval . ' ms', 0);
    }
}
