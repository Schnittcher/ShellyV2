<?php

declare(strict_types=1);
trait XMODServices
{
    public static $services = [

        'linkedgo-st-802-hvac' => [
            'enable' => [
                'name'         => 'State',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                ],
                'receive' => 'boolean:201'
            ],
            'current_temperature' => [
                'name'         => 'Current Temperature',
                'action'       => false,
                'type'         => VARIABLETYPE_FLOAT,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' °C',
                    'MIN'          => 0,
                    'MAX'          => 100,
                ],
                'receive' => 'number:201'
            ],
            'target_temperature' => [
                'name'         => 'Target Temperature',
                'action'       => true,
                'type'         => VARIABLETYPE_FLOAT,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' °C',
                    'MIN'          => 5,
                    'MAX'          => 30,
                ],
                'receive' => 'number:203'
            ],
            'fan_speed' => [
                'name'         => 'Fan Speed',
                'action'       => true,
                'type'         => VARIABLETYPE_STRING,
                'presentation' => [
                    'PRESENTATION'    => VARIABLE_PRESENTATION_ENUMERATION,
                    'ICON'            => 'fan',
                    'LAYOUT'          => 1,
                    'DISPLAY'         => 2,
                    'OPTIONS'         => [
                        [
                            'Value'                 => 'auto',
                            'Caption'               => 'Auto',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 65280,
                        ],
                        [
                            'Value'                 => 'low',
                            'Caption'               => 'Low',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                        [
                            'Value'                 => 'medium',
                            'Caption'               => 'Medium',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                        [
                            'Value'                 => 'high',
                            'Caption'               => 'High',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                    ],
                ],
                'receive' => 'enum:200'
            ],
            'working_mode' => [
                'name'         => 'Mode',
                'action'       => true,
                'type'         => VARIABLETYPE_STRING,
                'presentation' => [
                    'PRESENTATION'    => VARIABLE_PRESENTATION_ENUMERATION,
                    'ICON'            => 'info',
                    'LAYOUT'          => 1,
                    'DISPLAY'         => 2,
                    'OPTIONS'         => [
                        [
                            'Value'                 => 'cool',
                            'Caption'               => 'Cool',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 65280,
                        ],
                        [
                            'Value'                 => 'dry',
                            'Caption'               => 'Dry',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                        [
                            'Value'                 => 'floor_heating',
                            'Caption'               => 'Floor heating',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                        [
                            'Value'                 => 'Heat',
                            'Caption'               => 'Heat',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                        [
                            'Value'                 => 'ventilation',
                            'Caption'               => 'Ventilation',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                        [
                            'Value'                 => 'boost',
                            'Caption'               => 'Boost',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'Color'                 => 16711680,
                        ],
                    ],
                ],
                'receive' => 'enum:201'
            ],
            'anti_freeze' => [
                'name'         => 'Anti Freeze',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                ],
                'receive' => 'boolean:200'
            ],
            'current_humidity' => [
                'name'         => 'Humidity',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' %',
                    'ICON'         => 'Gauge',
                    'MIN'          => 0,
                    'MAX'          => 100,
                    'DIGITS'       => 2,
                ],
                'receive' => 'number:200'
            ],
            'target_humidity' => [
                'name'         => 'Target Humidity',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' %',
                    'ICON'         => 'Gauge',
                    'MIN'          => 40,
                    'MAX'          => 75,
                    'DIGITS'       => 2,
                ],
                'receive' => 'number:202'
            ],
        ],

        'linkedgo-st1820-floor-thermostat' => [
            'enable' => [
                'name'         => 'State',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                ],
                'receive' => 'boolean:202'
            ],
            'current_temperature' => [
                'name'         => 'Current Temperature',
                'action'       => false,
                'type'         => VARIABLETYPE_FLOAT,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' °C',
                    'MIN'          => 0,
                    'MAX'          => 100,
                ],
                'receive' => 'number:201'
            ],
            'target_temperature' => [
                'name'         => 'Target Temperature',
                'action'       => true,
                'type'         => VARIABLETYPE_FLOAT,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' °C',
                    'MIN'          => 5,
                    'MAX'          => 30,
                ],
                'receive' => 'number:202'
            ],
            'anti_freeze' => [
                'name'         => 'Anti Freeze',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                ],
                'receive' => 'boolean:200'
            ],
            'current_humidity' => [
                'name'         => 'Humidity',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' %',
                    'ICON'         => 'Gauge',
                    'MIN'          => 0,
                    'MAX'          => 100,
                    'DIGITS'       => 2,
                ],
                'receive' => 'number:200'
            ],
            'child_lock' => [
                'name'         => 'Child Lock',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                ],
                'receive' => 'boolean:201'
            ],
        ],
        'simple-water-valve-controller' => [
            'position' => [
                'name'         => 'Position',
                'type'         => VARIABLETYPE_INTEGER,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER,
                    'SUFFIX'       => ' %',
                    'USAGE_TYPE'   => 4
                ],
                'receive' => 'number:200'
            ],
            'has_Power' => [
                'name'         => 'Power supply',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                ],
                'receive' => 'boolean:200'
            ],
            'temperature' => [
                'name'         => 'Current Temperature',
                'action'       => false,
                'type'         => VARIABLETYPE_FLOAT,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' °C',
                    'MIN'          => 0,
                    'MAX'          => 100,
                ],
                'receive'           => 'temperature:100',
                'receivePayloadKey' => 'tC'

            ],
        ],
        'neo-water-valve-advanced' => [
            'state' => [
                'name'         => 'State',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'ICON'         => 'Valve',
                    'OPTIONS'      => [
                        [
                            'Value'                 => true,
                            'Caption'               => 'Open',
                            'IconActive'            => false,
                            'IconValue'             => '',
                            'ColorActive'           => true,
                            'ColorValue'            => 65280,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1
                        ],
                        [
                            'Value'                 => false,
                            'Caption'               => 'Closed',
                            'IconActive'            => false,
                            'IconValue'             => '',
                            'ColorActive'           => true,
                            'ColorValue'            => 16711680,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1
                        ]
                    ],
                ],

                'receive' => 'boolean:200'
            ],
            'flow_rate' => [
                'name'         => 'Flow rate',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' m3/min',
                    'ICON'         => 'water',
                    'MIN'          => 0,
                    'MAX'          => 0.075,
                    'DIGITS'       => 2
                ],
                'receive' => 'number:200'
            ],
            'water_pressure' => [
                'name'         => 'Water Pressure',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' kPa',
                    'ICON'         => 'water',
                    'MIN'          => 0,
                    'MAX'          => 1350
                ],
                'receive' => 'number:201'
            ],
            'water_temperature' => [
                'name'         => 'Water temperature',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' °C',
                    'ICON'         => 'water',
                    'MIN'          => -25,
                    'MAX'          => 80
                ],
                'receive' => 'number:202'
            ],
            'water_consumption' => [
                'name'         => 'Water consumption',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' m3',
                    'ICON'         => 'water'
                ],
                'receive'     => 'object:200',
                'objectValue' => 'counter:total'
            ],

        ],
        // Shelly EV-Charger (Ident-Namen für die schreibbaren Felder ('start_charging',
        // 'current_limit') entsprechen bewusst exakt "attrs.role" aus Shelly.GetComponents, da
        // RequestAction() beim Schreiben 'role' => $Ident sendet - ohne diese Übereinstimmung würde
        // das Gerät den Befehl keiner Komponente zuordnen können.
        'shelly-ev-charger' => [
            'start_charging' => [
                'name'         => 'Start Charging',
                'type'         => VARIABLETYPE_BOOLEAN,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_SWITCH,
                ],
                'receive' => 'boolean:200'
            ],
            'work_state' => [
                'name'         => 'Charger state',
                'type'         => VARIABLETYPE_STRING,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION'    => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'ICON'            => 'info',
                    'OPTIONS'         => [
                        [
                            'Value'                 => 'charger_free',
                            'Caption'               => 'Free',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 65280,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                        [
                            'Value'                 => 'charger_insert',
                            'Caption'               => 'Insert',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 16753920,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                        [
                            'Value'                 => 'charger_free_fault',
                            'Caption'               => 'Free fault',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 16711680,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                        [
                            'Value'                 => 'charger_wait',
                            'Caption'               => 'Wait',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 16753920,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                        [
                            'Value'                 => 'charger_charging',
                            'Caption'               => 'Charging',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 65280,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                        [
                            'Value'                 => 'charger_pause',
                            'Caption'               => 'Pause',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 16753920,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                        [
                            'Value'                 => 'charger_end',
                            'Caption'               => 'End',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 65280,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                        [
                            'Value'                 => 'charger_fault',
                            'Caption'               => 'Fault',
                            'IconActive'            => false,
                            'IconValue'             => 'info',
                            'ColorActive'           => true,
                            'ColorValue'            => 16711680,
                            'ContentColorActive'    => false,
                            'ContentColorValue'     => -1,
                        ],
                    ],
                ],
                'receive' => 'enum:200'
            ],
            'current_limit' => [
                'name'         => 'Current limit',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => true,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER,
                    'SUFFIX'       => ' A',
                    'MIN'          => 6,
                    'MAX'          => 16,
                ],
                'receive' => 'number:200'
            ],
            'energy_charge' => [
                'name'         => 'Session energy',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' kWh',
                ],
                'receive' => 'number:201'
            ],
            'time_charge' => [
                'name'         => 'Session duration',
                'type'         => VARIABLETYPE_INTEGER,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' min',
                ],
                'receive' => 'number:202'
            ],
            //Ab hier: mehrere Unterwerte aus demselben "object:200"-Event (siehe
            //findKeysByReceive() in ShellyXT1Device/module.php, die deshalb alle passenden
            //Idents pro Event liefert statt nur den ersten Treffer).
            'total_consumption' => [
                'name'         => 'Total consumption',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' kWh',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'counter:total'
            ],
            'total_current' => [
                'name'         => 'Total current',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' A',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'total_current'
            ],
            'total_power' => [
                'name'         => 'Total power',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' W',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'total_power'
            ],
            'total_active_energy' => [
                'name'         => 'Total active energy',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' kWh',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'total_act_energy'
            ],
            'phase_a_voltage' => [
                'name'         => 'Phase A voltage',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' V',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_a:voltage'
            ],
            'phase_a_current' => [
                'name'         => 'Phase A current',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' A',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_a:current'
            ],
            'phase_a_power' => [
                'name'         => 'Phase A power',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' W',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_a:power'
            ],
            'phase_b_voltage' => [
                'name'         => 'Phase B voltage',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' V',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_b:voltage'
            ],
            'phase_b_current' => [
                'name'         => 'Phase B current',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' A',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_b:current'
            ],
            'phase_b_power' => [
                'name'         => 'Phase B power',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' W',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_b:power'
            ],
            'phase_c_voltage' => [
                'name'         => 'Phase C voltage',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' V',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_c:voltage'
            ],
            'phase_c_current' => [
                'name'         => 'Phase C current',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' A',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_c:current'
            ],
            'phase_c_power' => [
                'name'         => 'Phase C power',
                'type'         => VARIABLETYPE_FLOAT,
                'action'       => false,
                'presentation' => [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => ' W',
                ],
                'receive'     => 'object:200',
                'objectValue' => 'phase_c:power'
            ],
        ],
    ];
}
