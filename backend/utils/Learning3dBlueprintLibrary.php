<?php
/**
 * 3D Learning Blueprint & General Semantic Scene Synthesizer (Refined Variant-Exact Edition)
 *
 * Strictly separates visually distinct hardware variants so they are never substituted:
 * - arduino_uno_r3_smd (ATmega328P TQFP-32 SMD + CH340G + dual 47uF caps + ICSP right pins)
 * - arduino_uno_r3_dip (ATmega328P DIP-28 socketed)
 * - ir_obstacle_fc51 (MH-B / FC-51 digital IR obstacle avoidance module: black Rx + clear Tx + LM393 + blue pot + 3 pins, NO fake cm readout)
 * - pir_motion_hcsr501 (Fresnel dome passive infrared motion sensor)
 * - ultrasonic_hcsr04 (HC-SR04 twin ultrasonic cylinders + 4 MHz crystal + 343 m/s echo formula)
 * - lidar_sensor (Optical Time-of-Flight laser scanner + c = 299,792,458 m/s)
 * - recycling_sorting_robot (Dual articulated sorting robotic arms + conveyor + colored bins)
 * - General runtime semantic domain synthesizer for ANY previously unseen educational object
 */

class Learning3dBlueprintLibrary
{
    /**
     * Strictly resolve exact hardware/object variant key from confirmed name + descriptors.
     * Never conflates IR Obstacle, PIR Motion, Ultrasonic, and LiDAR sensors.
     */
    public static function matchRegistryKey(string $query, array $context = []): ?string
    {
        $combined = strtolower(trim(
            $query . ' ' .
            ($context['model_number'] ?? '') . ' ' .
            ($context['manufacturer'] ?? '') . ' ' .
            ($context['board_version'] ?? '') . ' ' .
            ($context['filenames'] ?? '')
        ));
        if ($combined === '') {
            return null;
        }

        // 1. Ultrasonic Sensors (must NOT capture IR or PIR)
        if (preg_match('/\b(hc[-_ ]?sr04|hcsr04|ultrasonic|us[-_ ]?100|sonar range)/i', $combined)) {
            return 'ultrasonic_hcsr04';
        }

        // 2. PIR Passive Infrared Motion Sensors (distinct dome sensor, never IR obstacle module!)
        if (preg_match('/\b(pir|hc[-_ ]?sr501|sr501|am312|passive infrared|pyroelectric)\b/i', $combined)) {
            return 'pir_motion_hcsr501';
        }

        // 3. IR Obstacle Avoidance Sensor Module (MH-B / FC-51 / KY-032)
        if (preg_match('/\b(ir\s*sensor|ir\s*obstacle|infrared\s*obstacle|obstacle\s*avoidance|fc[-_ ]?51|mh[-_ ]?b|ky[-_ ]?032|hw[-_ ]?201|ir\s*module|infrared\s*sensor|ir\s*proximity)\b/i', $combined)) {
            return 'ir_obstacle_fc51';
        }

        // 4. LiDAR Time-of-Flight Optical Laser Scanner
        if (preg_match('/\b(lidar|rplidar|vl53l0x|vl53l1x|tfmini|laser\s*range|time[- ]of[- ]flight\s*sensor)\b/i', $combined)) {
            return 'lidar_sensor';
        }

        // 5. Arduino Uno R3 SMD vs DIP variants
        if (preg_match('/\b(arduino|uno\s*r3|atmega328)\b/i', $combined)) {
            $visual = $context['visual_traits'] ?? [];
            $isSmdNamed = (bool) preg_match('/\b(smd|ch340|tqfp|compact|clone)\b/i', $combined);
            $isDipNamed = (bool) preg_match('/\b(dip|atmel\s*pu|through[- ]hole)\b/i', $combined);
            $isSmdVisual = !empty($visual['arduino_smd_score']) && (float) $visual['arduino_smd_score'] >= 0.45;
            if ($isSmdNamed || (!$isDipNamed && $isSmdVisual)) {
                return 'arduino_uno_r3_smd';
            }
            return 'arduino_uno_r3_dip';
        }

        // 6. Recycling / Automated Sorting Robot Cell
        if (preg_match('/(recycling\s*robot|sorting\s*robot|waste\s*sorting|robotic\s*sorting|recycling\s*arm)/i', $combined)) {
            return 'recycling_sorting_robot';
        }

        if (preg_match('/\b(dc\s*motor|brushed\s*motor|electric\s*motor)\b/i', $combined)) {
            return 'dc_electric_motor';
        }
        if (strpos($combined, 'microscope') !== false) {
            return 'compound_microscope';
        }

        return null;
    }

    public static function getVerifiedLessonSpec(string $key, array $context = []): ?array
    {
        $singleViewNote = ($context['photo_count'] ?? 1) <= 1
            ? 'Single-view photo upload supplemented with variant-matched educational 3D reference geometry; non-visible back/underside traces follow standard hardware layout.'
            : 'Multi-view photos supplemented with variant-matched educational 3D geometry.';

        if ($key === 'arduino_uno_r3_smd' || $key === 'arduino_uno_r3_dip') {
            $isSmd = ($key === 'arduino_uno_r3_smd');
            $pcbColor = $isSmd ? '#0A5EA8' : '#00878F';
            $variantLabel = $isSmd ? 'Arduino Uno R3 (SMD CH340 Variant)' : 'Arduino Uno R3 (DIP-28 Variant)';
            $mcuLabel = $isSmd ? 'ATmega328P-AU (TQFP-32 SMD)' : 'ATmega328P-PU (DIP-28)';
            $bridgeLabel = $isSmd ? 'CH340G USB-Serial IC' : 'ATmega16U2 USB-Serial Bridge';

            $nodes = [
                ['id' => 'pcb_base', 'name' => $isSmd ? 'Uno SMD Blue PCB' : 'Uno R3 Teal PCB', 'shape' => 'box', 'dimensions' => [3.45, 0.14, 2.68], 'position' => [0, 0.07, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $pcbColor, 'metalness' => 0.15, 'roughness' => 0.42]],
                ['id' => 'usb_port', 'name' => 'USB Type-B Port', 'shape' => 'box', 'dimensions' => [0.76, 0.52, 0.62], 'position' => [-1.52, 0.40, -0.58], 'rotation' => [0, 0, 0], 'material' => ['color' => '#D4DAE0', 'metalness' => 0.88, 'roughness' => 0.22]],
                ['id' => 'power_jack', 'name' => 'Barrel Power Jack (7-15V)', 'shape' => 'box', 'dimensions' => [0.72, 0.52, 0.48], 'position' => [-1.50, 0.40, 0.86], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1C1F24', 'metalness' => 0.1, 'roughness' => 0.65]],
                ['id' => 'voltage_reg', 'name' => '5V Voltage Regulator (AMS1117)', 'shape' => 'box', 'dimensions' => [0.38, 0.16, 0.26], 'position' => [-1.05, 0.22, 0.52], 'rotation' => [0, 0, 0], 'material' => ['color' => '#262B33', 'metalness' => 0.45, 'roughness' => 0.4]],
                ['id' => 'reset_btn', 'name' => 'Reset Pushbutton', 'shape' => 'box', 'dimensions' => [0.24, 0.16, 0.18], 'position' => [-1.38, 0.22, -1.08], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E11D48', 'metalness' => 0.1, 'roughness' => 0.4]],
                ['id' => 'digital_headers', 'name' => 'Digital Pins Rail (D0–D13, SDA/SCL)', 'shape' => 'box', 'dimensions' => [2.25, 0.34, 0.18], 'position' => [0.42, 0.31, -1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#14171A', 'metalness' => 0.1, 'roughness' => 0.6]],
                ['id' => 'power_headers', 'name' => 'Power Header Pins (IOREF, 3.3V, 5V, GND, Vin)', 'shape' => 'box', 'dimensions' => [0.95, 0.34, 0.18], 'position' => [-0.25, 0.31, 1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#14171A', 'metalness' => 0.1, 'roughness' => 0.6]],
                ['id' => 'analog_headers', 'name' => 'Analog Input Rail (A0–A5)', 'shape' => 'box', 'dimensions' => [0.78, 0.34, 0.18], 'position' => [0.88, 0.31, 1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#14171A', 'metalness' => 0.1, 'roughness' => 0.6]],
                ['id' => 'icsp_pins', 'name' => 'ICSP 6-Pin Programming Header', 'shape' => 'pin_row', 'dimensions' => ['count' => 3, 'spacing' => 0.13, 'radius' => 0.022, 'height' => 0.28], 'position' => [1.46, 0.28, 0.05], 'rotation' => [0, 1.5708, 0], 'material' => ['color' => '#FACC15', 'metalness' => 0.85, 'roughness' => 0.25]],
                ['id' => 'onboard_pwr_led', 'name' => 'Onboard ON LED', 'shape' => 'box', 'dimensions' => [0.10, 0.06, 0.06], 'position' => [1.18, 0.17, -0.35], 'rotation' => [0, 0, 0], 'material' => ['color' => '#22C55E', 'emissive' => '#22C55E', 'emissiveIntensity' => 0.85]],
                ['id' => 'onboard_l_led', 'name' => 'Onboard LED (L - Pin 13)', 'shape' => 'box', 'dimensions' => [0.10, 0.06, 0.06], 'position' => [-0.55, 0.17, -0.78], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F59E0B', 'emissive' => '#F59E0B', 'emissiveIntensity' => 0.1]],
                // External Virtual Breadboard & Pin 13 LED Load
                ['id' => 'mini_breadboard', 'name' => 'External Output Breadboard', 'shape' => 'box', 'dimensions' => [1.35, 0.16, 1.45], 'position' => [2.65, 0.08, -0.75], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F8FAFC', 'metalness' => 0.05, 'roughness' => 0.6]],
                ['id' => 'wire_d13', 'name' => 'Pin D13 Output Wire', 'shape' => 'box', 'dimensions' => [1.72, 0.05, 0.05], 'position' => [1.45, 0.50, -1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EF4444', 'metalness' => 0.15, 'roughness' => 0.45]],
                ['id' => 'wire_gnd', 'name' => 'GND Return Wire', 'shape' => 'box', 'dimensions' => [1.88, 0.05, 0.05], 'position' => [1.45, 0.50, -0.46], 'rotation' => [0, 0, 0], 'material' => ['color' => '#111827', 'metalness' => 0.15, 'roughness' => 0.5]],
                ['id' => 'resistor_220', 'name' => '220 Ω Current-Limiting Resistor', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.075, 'radiusBottom' => 0.075, 'height' => 0.45], 'position' => [2.52, 0.24, -1.16], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#D6B88D', 'metalness' => 0.1, 'roughness' => 0.5]],
                ['id' => 'virtual_led', 'name' => 'Virtual Red LED (Pin 13 Load)', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.19], 'position' => [2.95, 0.42, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#DC2626', 'emissive' => '#EF4444', 'emissiveIntensity' => 0.1, 'transparent' => true, 'opacity' => 0.9]],
                ['id' => 'virtual_led_base', 'name' => 'LED Base Rim', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.18, 'radiusBottom' => 0.21, 'height' => 0.18], 'position' => [2.95, 0.25, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#991B1B', 'metalness' => 0.2, 'roughness' => 0.4]],
            ];

            if ($isSmd) {
                // Authentic SMD layout matching uploaded Uno SMD photo: SOIC-16 CH340G + dual 47uF aluminum caps + TQFP-32 rotated 45 deg + 12MHz crystal
                $nodes[] = ['id' => 'usb_serial_ic', 'name' => 'CH340G USB-Serial IC', 'shape' => 'box', 'dimensions' => [0.22, 0.10, 0.48], 'position' => [-0.88, 0.19, -0.58], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1A1E24', 'metalness' => 0.2, 'roughness' => 0.48]];
                $nodes[] = ['id' => 'atmega328p', 'name' => 'ATmega328P-AU (TQFP-32 SMD)', 'shape' => 'box', 'dimensions' => [0.46, 0.10, 0.46], 'position' => [0.25, 0.19, 0.28], 'rotation' => [0, 0.785, 0], 'material' => ['color' => '#181B20', 'metalness' => 0.22, 'roughness' => 0.45]];
                $nodes[] = ['id' => 'cap_47_1', 'name' => '47µF 25V Power Filter Capacitor A', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.16, 'radiusBottom' => 0.16, 'height' => 0.34], 'position' => [-0.82, 0.31, 0.85], 'rotation' => [0, 0, 0], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.88, 'roughness' => 0.2]];
                $nodes[] = ['id' => 'cap_47_2', 'name' => '47µF 25V Power Filter Capacitor B', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.16, 'radiusBottom' => 0.16, 'height' => 0.34], 'position' => [-0.42, 0.31, 0.85], 'rotation' => [0, 0, 0], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.88, 'roughness' => 0.2]];
                $nodes[] = ['id' => 'crystal_16mhz', 'name' => '16 MHz SMD Resonator', 'shape' => 'box', 'dimensions' => [0.22, 0.08, 0.16], 'position' => [0.85, 0.18, 0.12], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.85, 'roughness' => 0.22]];
            } else {
                // Classic DIP-28 socketed microcontroller layout
                $nodes[] = ['id' => 'usb_serial_ic', 'name' => 'ATmega16U2 USB-Serial Bridge', 'shape' => 'box', 'dimensions' => [0.34, 0.08, 0.34], 'position' => [-0.88, 0.18, -0.62], 'rotation' => [0, 0.785, 0], 'material' => ['color' => '#1F242B', 'metalness' => 0.2, 'roughness' => 0.5]];
                $nodes[] = ['id' => 'atmega328p', 'name' => 'ATmega328P-PU (DIP-28)', 'shape' => 'box', 'dimensions' => [1.75, 0.22, 0.46], 'position' => [0.42, 0.25, 0.42], 'rotation' => [0, 0, 0], 'material' => ['color' => '#181B20', 'metalness' => 0.22, 'roughness' => 0.48]];
                $nodes[] = ['id' => 'mcu_pins_top', 'name' => 'DIP IC Pin Array Top', 'shape' => 'pin_row', 'dimensions' => ['count' => 14, 'spacing' => 0.115, 'radius' => 0.018, 'height' => 0.14], 'position' => [0.42, 0.17, 0.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.2]];
                $nodes[] = ['id' => 'mcu_pins_bot', 'name' => 'DIP IC Pin Array Bottom', 'shape' => 'pin_row', 'dimensions' => ['count' => 14, 'spacing' => 0.115, 'radius' => 0.018, 'height' => 0.14], 'position' => [0.42, 0.17, 0.68], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.2]];
                $nodes[] = ['id' => 'crystal_16mhz', 'name' => '16 MHz Quartz Crystal', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.09, 'radiusBottom' => 0.09, 'height' => 0.28], 'position' => [-0.46, 0.22, -0.04], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#CFD8E3', 'metalness' => 0.92, 'roughness' => 0.18]];
            }

            return [
                'title' => "{$variantLabel} — Digital Output & Microcontroller Lab",
                'subject' => 'Embedded Systems & Electronics',
                'object_name' => $variantLabel,
                'variant_key' => $key,
                'object_category' => 'electronics',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote,
                'summary_explanation' => "The {$variantLabel} uses the {$mcuLabel} processor and {$bridgeLabel} on a standard Uno Rev 3 pinout (14 digital I/O, 6+ analog inputs) to execute uploaded sketches in an Input → Program → Output cycle.",
                'working_principle' => "Input → Program → Output: A compiled sketch travels from USB Type-B through {$bridgeLabel} into {$mcuLabel}. In loop(), the MCU switches Pin D13 between HIGH (5 V) and LOW (0 V), driving current through a 220 Ω current-limiting resistor to light an external LED.",
                'learning_objectives' => [
                    "Distinguish {$variantLabel} surface/package components ({$mcuLabel}, {$bridgeLabel}, voltage regulation, headers).",
                    'Trace the Input → Program → Output loop inside a microcontroller circuit.',
                    'Understand how pinMode(), digitalWrite(), and delay() control Pin 13 output timing.',
                ],
                'example_application' => 'Virtual Pin 13 LED Blink Lab: A virtual LED wired through a 220 Ω resistor turns ON when digitalWrite(13, HIGH) outputs 5 V and OFF when digitalWrite(13, LOW) sets 0 V.',
                'scene_spec' => [
                    'version' => '1.1',
                    'metadata' => [
                        'object_name' => $variantLabel,
                        'variant_key' => $key,
                        'category' => 'electronics',
                        'simulation_disclaimer' => 'Educational Simulation: illustrates Input → Program → Output logic and simplified Pin 13 LED current path at classroom observation speed.',
                        'camera' => ['position' => [0.4, 4.4, 4.6], 'target' => [0.3, 0.2, 0.0]],
                    ],
                    'geometry_nodes' => $nodes,
                    'hotspots' => [
                        ['id' => 'hs_usb', 'node_id' => 'usb_port', 'label' => 'USB Port & Bridge (' . ($isSmd ? 'CH340G' : '16U2') . ')', 'role' => 'Programming & 5V Power', 'purpose' => "Transfers compiled sketches via {$bridgeLabel} and provides regulated 5V DC power.", 'position' => [-1.52, 0.72, -0.58]],
                        ['id' => 'hs_mcu', 'node_id' => 'atmega328p', 'label' => $mcuLabel, 'role' => 'Microcontroller CPU', 'purpose' => '8-bit AVR CPU executing setup() and loop() instructions and toggling digital/PWM pins.', 'position' => $isSmd ? [0.25, 0.42, 0.28] : [0.42, 0.48, 0.42]],
                        ['id' => 'hs_pwr', 'node_id' => 'power_jack', 'label' => 'Barrel Jack & Filter Caps', 'role' => 'External Power (7–12/15V)', 'purpose' => 'Regulates external DC voltage down to stable 5V and 3.3V rails using electrolytic filter capacitors.', 'position' => [-1.50, 0.72, 0.86]],
                        ['id' => 'hs_digital', 'node_id' => 'digital_headers', 'label' => 'Digital Pins (D0–D13)', 'role' => 'Digital I/O Header', 'purpose' => '14 logic pins operating at 5V (HIGH) / 0V (LOW). Pin D13 connects to our external LED load.', 'position' => [0.42, 0.56, -1.16]],
                        ['id' => 'hs_analog', 'node_id' => 'analog_headers', 'label' => 'Analog Inputs (A0–A5)', 'role' => '10-bit ADC Inputs', 'purpose' => 'Samples continuous analog voltages (0–5V) into digital integers (0–1023).', 'position' => [0.88, 0.56, 1.16]],
                        ['id' => 'hs_led', 'node_id' => 'virtual_led', 'label' => 'Virtual LED + 220 Ω Resistor', 'role' => 'Digital Output Load', 'purpose' => 'Emits red light when Pin D13 goes HIGH (5V); resistor limits current to ~13.6 mA.', 'position' => [2.95, 0.68, -0.82]],
                    ],
                    'simulation' => [
                        'mode' => 'circuit_blink',
                        'controls' => [
                            ['id' => 'blink_interval_ms', 'label' => 'Blink Interval (delay)', 'unit' => 'ms', 'min' => 150, 'max' => 2000, 'step' => 50, 'default' => 800],
                        ],
                        'led_nodes' => ['virtual_led', 'onboard_l_led'],
                        'signal_path' => [
                            [-1.4, 0.4, -0.58],
                            [-0.88, 0.25, -0.58],
                            [$isSmd ? 0.25 : 0.42, 0.32, $isSmd ? 0.28 : 0.42],
                            [0.65, 0.38, -1.16],
                            [2.52, 0.32, -1.16],
                            [2.95, 0.42, -0.82],
                            [2.3, 0.50, -0.46],
                            [0.55, 0.35, -1.16],
                        ],
                        'program_snippet' => [
                            'title' => 'Blink.ino (Input → Program → Output)',
                            'lines' => [
                                'void setup() {',
                                '  pinMode(13, OUTPUT); // Configure Pin D13 as output',
                                '}',
                                'void loop() {',
                                '  digitalWrite(13, HIGH); // Drive 5V to LED',
                                '  delay(blinkInterval);',
                                '  digitalWrite(13, LOW);  // Drop to 0V (LED OFF)',
                                '  delay(blinkInterval);',
                                '}',
                            ],
                        ],
                        'steps' => [
                            ['title' => '1. Program Upload (Input)', 'description' => "Compiled sketch loads over USB-B and {$bridgeLabel} into MCU Flash."],
                            ['title' => '2. MCU Execution (Program)', 'description' => 'ATmega328P runs digitalWrite(13, HIGH) inside loop().'],
                            ['title' => '3. Output Current Flow (Output)', 'description' => '5V flows out Pin D13, across the 220 Ω resistor (~13.6 mA), lighting the LED and returning to GND.'],
                            ['title' => '4. LOW Delay Cycle', 'description' => 'digitalWrite(13, LOW) drops Pin 13 to 0V and switches the LED OFF.'],
                        ],
                    ],
                ],
            ];
        }

        if ($key === 'ir_obstacle_fc51') {
            return [
                'title' => 'IR Obstacle Avoidance Module (MH-B / FC-51) — Interactive Lab',
                'subject' => 'Electronics, Embedded Sensors & Robotics',
                'object_name' => 'IR Obstacle Avoidance Sensor Module (MH-B / FC-51)',
                'variant_key' => 'ir_obstacle_fc51',
                'object_category' => 'electronics',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote . ' Digital comparator module modeled with TX IR emitter, RX black photodiode, LM393 comparator IC, blue sensitivity trimmer pot, and 3-pin OUT/GND/VCC header.',
                'summary_explanation' => 'The FC-51 / MH-B Infrared (IR) Obstacle Avoidance Sensor detects nearby obstacles using active infrared light reflection and an LM393 voltage comparator. Unlike ultrasonic/LiDAR rangefinders, this digital module outputs a binary LOW (0V, Obstacle Detected) or HIGH (5V, Path Clear) signal rather than an exact distance measurement.',
                'working_principle' => 'An active IR LED continuously emits modulated infrared beams (~940 nm) forward. When an obstacle moves within the potentiometer-set detection threshold, IR photons reflect off its surface onto the dark IR photodiode receiver, dropping comparator input voltage below the potentiometer reference so OUT switches LOW (0V) and lights the green Obstacle Detection LED.',
                'learning_objectives' => [
                    'Distinguish an active IR Obstacle module (Tx/Rx LEDs + LM393 + 3-pin header) from a PIR dome sensor or Ultrasonic/LiDAR rangefinder.',
                    'Understand how infrared light reflection intensity triggers the LM393 voltage comparator threshold.',
                    'Observe why adjusting the onboard potentiometer alters the effective trigger sensitivity threshold, while output remains binary (Detected vs Clear).',
                ],
                'example_application' => 'Line Follower / Obstacle Avoiding Robot Bumper: Move the reflective obstacle in 3D or adjust the sensitivity knob to watch reflected IR waves cross the comparator threshold and toggle the OUT pin & onboard detection LED.',
                'scene_spec' => [
                    'version' => '1.1',
                    'metadata' => [
                        'object_name' => 'IR Obstacle Avoidance Sensor Module (MH-B / FC-51)',
                        'variant_key' => 'ir_obstacle_fc51',
                        'category' => 'electronics',
                        'simulation_disclaimer' => 'Educational Digital Sensor Simulation: IR beams (invisible 940 nm in real hardware) are rendered visibly as glowing rays. This basic digital IR module detects obstacle presence (HIGH/LOW) rather than exact centimeter distance.',
                        'camera' => ['position' => [0.6, 2.7, 4.6], 'target' => [0.4, 0.55, 0.0]],
                    ],
                    'geometry_nodes' => [
                        // Module Mounting Stand & Optical Bench
                        ['id' => 'ir_bench', 'name' => 'Sensor Detection Track', 'shape' => 'box', 'dimensions' => [6.4, 0.08, 1.8], 'position' => [0.6, 0.04, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.2, 'roughness' => 0.72]],
                        ['id' => 'ir_stand', 'name' => 'Module Test Mount', 'shape' => 'box', 'dimensions' => [0.95, 0.48, 0.95], 'position' => [-1.75, 0.30, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.35, 'roughness' => 0.5]],
                        // Compact Rectangular Dark Blue PCB (exact MH-B / FC-51 proportions)
                        ['id' => 'ir_pcb', 'name' => 'MH-B / FC-51 Blue PCB', 'shape' => 'box', 'dimensions' => [1.85, 0.10, 0.92], 'position' => [-1.62, 0.58, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#0B5ED7', 'metalness' => 0.15, 'roughness' => 0.38]],
                        // Bottom Front: Clear/White IR Emitter LED (TX) pointing +X toward obstacle
                        ['id' => 'ir_emitter_tx', 'name' => 'Clear IR Emitter LED (TX)', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.13, 'radiusBottom' => 0.13, 'height' => 0.42], 'position' => [-0.52, 0.62, 0.24], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#F1F5F9', 'emissive' => '#EF4444', 'emissiveIntensity' => 0.35, 'transparent' => true, 'opacity' => 0.85]],
                        // Top Front: Black/Dark IR Receiver Photodiode (RX) pointing +X
                        ['id' => 'ir_receiver_rx', 'name' => 'Black IR Photodiode Receiver (RX)', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.13, 'radiusBottom' => 0.13, 'height' => 0.42], 'position' => [-0.52, 0.62, -0.24], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#111827', 'metalness' => 0.25, 'roughness' => 0.22]],
                        // Blue Square Trimmer Potentiometer (Sensitivity Screw)
                        ['id' => 'ir_potentiometer', 'name' => 'Sensitivity Trimmer Potentiometer', 'shape' => 'box', 'dimensions' => [0.44, 0.24, 0.44], 'position' => [-1.42, 0.72, -0.18], 'rotation' => [0, 0, 0], 'material' => ['color' => '#2563EB', 'metalness' => 0.1, 'roughness' => 0.4]],
                        ['id' => 'ir_pot_dial', 'name' => 'Potentiometer Adjustment Screw', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.12, 'radiusBottom' => 0.12, 'height' => 0.06], 'position' => [-1.42, 0.85, -0.18], 'rotation' => [0, 0, 0], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.75, 'roughness' => 0.25]],
                        // 8-pin Black LM393 Comparator IC
                        ['id' => 'lm393_ic', 'name' => 'LM393 Dual Voltage Comparator IC', 'shape' => 'box', 'dimensions' => [0.38, 0.12, 0.26], 'position' => [-1.42, 0.68, 0.24], 'rotation' => [0, 0, 0], 'material' => ['color' => '#18181B', 'metalness' => 0.2, 'roughness' => 0.5]],
                        // Onboard Indicator LEDs: Power LED (left/back green) + Detection OUT LED
                        ['id' => 'ir_power_led', 'name' => 'Power Indicator LED', 'shape' => 'box', 'dimensions' => [0.10, 0.06, 0.08], 'position' => [-2.05, 0.65, -0.26], 'rotation' => [0, 0, 0], 'material' => ['color' => '#22C55E', 'emissive' => '#22C55E', 'emissiveIntensity' => 0.9]],
                        ['id' => 'ir_detect_led', 'name' => 'Obstacle Detection OUT LED', 'shape' => 'box', 'dimensions' => [0.12, 0.07, 0.09], 'position' => [-2.05, 0.65, 0.26], 'rotation' => [0, 0, 0], 'material' => ['color' => '#22C55E', 'emissive' => '#22C55E', 'emissiveIntensity' => 0.1]],
                        // Right-angle 3-pin Header (OUT, GND, VCC) on rear edge
                        ['id' => 'ir_pins', 'name' => '3-Pin Header (OUT, GND, VCC)', 'shape' => 'pin_row', 'dimensions' => ['count' => 3, 'spacing' => 0.20, 'radius' => 0.025, 'height' => 0.48], 'position' => [-2.72, 0.58, 0], 'rotation' => [0, 1.5708, 1.5708], 'material' => ['color' => '#D4AF37', 'metalness' => 0.85, 'roughness' => 0.25]],
                        // Movable Obstacle Plate
                        ['id' => 'target_obstacle', 'name' => 'Movable Reflective Obstacle', 'shape' => 'box', 'dimensions' => [0.18, 1.25, 1.15], 'position' => [0.75, 0.68, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F8FAFC', 'metalness' => 0.1, 'roughness' => 0.45]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_tx', 'node_id' => 'ir_emitter_tx', 'label' => 'IR Emitter LED (Tx - Clear)', 'role' => 'Infrared Light Source', 'purpose' => 'Continuously transmits invisible ~940 nm infrared light outward ahead of the board.', 'position' => [-0.52, 0.86, 0.24]],
                        ['id' => 'hs_rx', 'node_id' => 'ir_receiver_rx', 'label' => 'IR Photodiode Receiver (Rx - Black)', 'role' => 'Reflected IR Detector', 'purpose' => 'Measures reflected IR photons bouncing off nearby obstacles; higher reflection reduces photodiode resistance.', 'position' => [-0.52, 0.86, -0.24]],
                        ['id' => 'hs_lm393', 'node_id' => 'lm393_ic', 'label' => 'LM393 Comparator IC', 'role' => 'Digital Threshold Switch', 'purpose' => 'Compares photodiode signal voltage against the potentiometer reference voltage to output digital LOW (detected) or HIGH (clear).', 'position' => [-1.42, 0.90, 0.24]],
                        ['id' => 'hs_pot', 'node_id' => 'ir_potentiometer', 'label' => 'Blue Trimmer Potentiometer', 'role' => 'Sensitivity Threshold Adjuster', 'purpose' => 'Turns clockwise/counter-clockwise to set the IR reflection threshold (approx. 2–30 cm nominal detection zone).', 'position' => [-1.42, 1.05, -0.18]],
                        ['id' => 'hs_pins', 'node_id' => 'ir_pins', 'label' => '3-Pin Header (OUT, GND, VCC)', 'role' => 'Power & Digital Output', 'purpose' => 'VCC connects to 3.3V–5V, GND to ground, OUT reads active-LOW (0V) when an obstacle is detected.', 'position' => [-2.72, 0.84, 0]],
                        ['id' => 'hs_obs', 'node_id' => 'target_obstacle', 'label' => 'Movable Obstacle (Draggable)', 'role' => 'Reflective Surface Target', 'purpose' => 'Drag closer/farther or use slider to move across the detection threshold and watch the digital OUT pin & LED change.', 'position' => [0.75, 1.38, 0]],
                    ],
                    'simulation' => [
                        'mode' => 'ir_obstacle_detect',
                        'emitter_node' => 'ir_emitter_tx',
                        'receiver_node' => 'ir_receiver_rx',
                        'target_node' => 'target_obstacle',
                        'detect_led_node' => 'ir_detect_led',
                        'sensor_front_x' => -0.32,
                        'target_min_x' => -0.05,
                        'target_max_x' => 3.55,
                        'controls' => [
                            ['id' => 'obstacle_position', 'label' => 'Obstacle Position (Close ↔ Far)', 'unit' => '%', 'min' => 5, 'max' => 100, 'step' => 1, 'default' => 32],
                            ['id' => 'sensitivity_pct', 'label' => 'Potentiometer Sensitivity', 'unit' => '%', 'min' => 15, 'max' => 95, 'step' => 5, 'default' => 60],
                        ],
                        'steps' => [
                            ['title' => '1. Active IR Transmission', 'description' => 'Clear IR LED emits forward ~940 nm infrared light continuously while VCC is powered.'],
                            ['title' => '2. Obstacle Reflection', 'description' => 'A nearby obstacle intercepts the beam and reflects infrared photons back toward the sensor.'],
                            ['title' => '3. Photodiode & LM393 Comparison', 'description' => 'Black photodiode current increases; LM393 checks if reflected signal exceeds the potentiometer threshold.'],
                            ['title' => '4. Digital Detection Output (OUT LED)', 'description' => 'When triggered, OUT pulls LOW (0V) and lights the Obstacle LED ON. No exact distance value is produced by this basic digital module.'],
                        ],
                    ],
                ],
            ];
        }

        if ($key === 'pir_motion_hcsr501') {
            return [
                'title' => 'PIR Passive Infrared Motion Sensor (HC-SR501) — Interactive Lab',
                'subject' => 'Electronics & Security Sensing',
                'object_name' => 'PIR Motion Sensor (HC-SR501)',
                'variant_key' => 'pir_motion_hcsr501',
                'object_category' => 'electronics',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote . ' Geodesic Fresnel lens covers dual pyroelectric IR sensor elements.',
                'summary_explanation' => 'A Passive Infrared (PIR) sensor (HC-SR501) does NOT emit light or measure distance — it passively detects sudden changes in mid-infrared body heat (~10 µm) across segmented Fresnel lens zones.',
                'working_principle' => 'A translucent white faceted Fresnel lens focuses warm infrared radiation onto two differential pyroelectric crystals inside the housing. When a warm body moves across zones, a differential voltage spike triggers the BISS0001 IC to output HIGH (3.3V) for an adjustable hold time.',
                'learning_objectives' => [
                    'Contrast passive PIR heat-motion sensing with active IR obstacle reflection and ultrasonic echo timing.',
                    'Understand how Fresnel lens segments create alternating detection zones.',
                ],
                'example_application' => 'Motion-Activated Hallway Light: Slide the warm target across the field of view to trigger pyroelectric zone changes and drive OUT HIGH (3.3V).',
                'scene_spec' => [
                    'version' => '1.1',
                    'metadata' => [
                        'object_name' => 'PIR Motion Sensor (HC-SR501)',
                        'variant_key' => 'pir_motion_hcsr501',
                        'category' => 'electronics',
                        'simulation_disclaimer' => 'Educational PIR Simulation: passively detects moving thermal sources crossing Fresnel lens zones (binary Motion / No Motion state, not distance).',
                        'camera' => ['position' => [0.8, 2.8, 4.6], 'target' => [0, 0.7, 0]],
                    ],
                    'geometry_nodes' => [
                        ['id' => 'pir_pcb', 'name' => 'HC-SR501 Green PCB', 'shape' => 'box', 'dimensions' => [1.85, 0.12, 1.45], 'position' => [0, 0.55, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#15803D', 'metalness' => 0.15, 'roughness' => 0.45]],
                        ['id' => 'fresnel_dome', 'name' => 'White Fresnel Lens Dome', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.65], 'position' => [0, 0.62, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F8FAFC', 'metalness' => 0.05, 'roughness' => 0.35, 'transparent' => true, 'opacity' => 0.88]],
                        ['id' => 'pir_pots', 'name' => 'Sensitivity & Delay Trimmers', 'shape' => 'box', 'dimensions' => [0.75, 0.18, 0.25], 'position' => [0, 0.40, 0.55], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EA580C', 'metalness' => 0.1, 'roughness' => 0.4]],
                        ['id' => 'pir_pins', 'name' => '3-Pin Header (VCC, OUT, GND)', 'shape' => 'pin_row', 'dimensions' => ['count' => 3, 'spacing' => 0.18, 'radius' => 0.025, 'height' => 0.40], 'position' => [0, 0.25, -0.58], 'rotation' => [0, 0, 0], 'material' => ['color' => '#FACC15', 'metalness' => 0.85, 'roughness' => 0.25]],
                        ['id' => 'target_obstacle', 'name' => 'Moving Thermal Subject', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.25, 'radiusBottom' => 0.30, 'height' => 1.2], 'position' => [-1.8, 0.65, 2.1], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EF4444', 'emissive' => '#F97316', 'emissiveIntensity' => 0.35]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_dome', 'node_id' => 'fresnel_dome', 'label' => 'Fresnel Multi-Zone Dome', 'role' => 'Infrared Optical Concentrator', 'purpose' => 'Focuses mid-infrared heat signatures onto dual pyroelectric sensors.', 'position' => [0, 1.38, 0]],
                        ['id' => 'hs_pots', 'node_id' => 'pir_pots', 'label' => 'Sensitivity & Hold Trimmers', 'role' => 'Timing & Range Control', 'purpose' => 'Orange trimmers set detection sensitivity and output hold time (Tx).', 'position' => [0.55, 0.45, 0.68]],
                        ['id' => 'hs_pins', 'node_id' => 'pir_pins', 'label' => '3-Pin Header (VCC, OUT, GND)', 'role' => 'Digital Signal Interface', 'purpose' => 'OUT rises to 3.3V HIGH when thermal movement occurs across zones.', 'position' => [0, 0.15, -0.82]],
                    ],
                    'simulation' => [
                        'mode' => 'process_flow',
                        'pulse_node' => 'fresnel_dome',
                        'particle_color' => '#F97316',
                        'flow_path' => [[-1.6, 0.9, 1.8], [-0.5, 1.1, 0.9], [0, 0.9, 0], [0, 0.3, -0.58]],
                        'controls' => [
                            ['id' => 'process_intensity', 'label' => 'Subject Crossing Speed', 'unit' => '%', 'min' => 20, 'max' => 200, 'step' => 20, 'default' => 100],
                        ],
                        'steps' => [
                            ['title' => '1. Passive Thermal Emission', 'description' => 'Warm body naturally radiates ~10 µm infrared waves without any sensor emission.'],
                            ['title' => '2. Fresnel Zone Focusing', 'description' => 'Segmented lens dome sweeps infrared energy across dual internal pyroelectric elements.'],
                            ['title' => '3. Motion Output Pulse', 'description' => 'Differential change drives OUT HIGH (3.3V) during motion & configured hold period.'],
                        ],
                    ],
                ],
            ];
        }

        if ($key === 'lidar_sensor') {
            return [
                'title' => 'LiDAR Sensor — Time-of-Flight Laser Ranging',
                'subject' => 'Optics, Sensors & Robotics',
                'object_name' => 'LiDAR Distance Sensor',
                'variant_key' => 'lidar_sensor',
                'object_category' => 'optics_ranging',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote,
                'summary_explanation' => 'A LiDAR (Light Detection and Ranging) sensor measures distance by firing rapid near-infrared laser pulses toward an obstacle and timing the exact nanosecond round-trip time-of-flight of reflected light.',
                'working_principle' => 'An emitter diode projects a collimated laser pulse. When the pulse strikes a target at distance d, a fraction of photons reflects back into the optical receiver lens and photodiode. Using the speed of light c ≈ 299,792,458 m/s, the processor calculates d = (c × t) ÷ 2.',
                'learning_objectives' => [
                    'Identify the laser emitter aperture, optical receiver lens, drive housing, and reflection target.',
                    'Apply the Time-of-Flight distance equation: distance = (speed of light × round-trip time) ÷ 2.',
                    'Distinguish illustrative visualization speed from physical speed of light and sensor range limits.',
                ],
                'example_application' => 'Autonomous Robot Obstacle Ranging: Move the obstacle back and forth and observe how nanosecond round-trip flight time scales linearly with distance.',
                'scene_spec' => [
                    'version' => '1.1',
                    'metadata' => [
                        'object_name' => 'LiDAR Time-of-Flight Sensor',
                        'variant_key' => 'lidar_sensor',
                        'category' => 'optics_ranging',
                        'simulation_disclaimer' => 'Illustrative Simulation: light pulses travel at 299,792,458 m/s in reality; optical travel is slowed dramatically on screen so you can watch emission, reflection, and reception.',
                        'camera' => ['position' => [2.2, 2.8, 5.2], 'target' => [1.1, 0.45, 0.0]],
                    ],
                    'geometry_nodes' => [
                        ['id' => 'lidar_base', 'name' => 'Mounting Base Plate', 'shape' => 'box', 'dimensions' => [1.45, 0.22, 1.45], 'position' => [-2.2, 0.11, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.45, 'roughness' => 0.42]],
                        ['id' => 'lidar_body', 'name' => 'Rotating Optical Turret', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.62, 'radiusBottom' => 0.65, 'height' => 0.56], 'position' => [-2.2, 0.50, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#0F172A', 'metalness' => 0.35, 'roughness' => 0.35]],
                        ['id' => 'lidar_ring', 'name' => 'Optical Trim Ring', 'shape' => 'torus', 'dimensions' => ['radius' => 0.63, 'tube' => 0.04], 'position' => [-2.2, 0.78, 0], 'rotation' => [1.5708, 0, 0], 'material' => ['color' => '#F97316', 'metalness' => 0.6, 'roughness' => 0.28]],
                        ['id' => 'emitter_lens', 'name' => 'Laser Emitter Lens', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.13, 'radiusBottom' => 0.13, 'height' => 0.12], 'position' => [-1.58, 0.56, -0.18], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#10B981', 'emissive' => '#10B981', 'emissiveIntensity' => 0.6, 'metalness' => 0.2, 'roughness' => 0.15]],
                        ['id' => 'receiver_lens', 'name' => 'Photodiode Receiver Lens', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.16, 'radiusBottom' => 0.16, 'height' => 0.12], 'position' => [-1.58, 0.56, 0.20], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#0EA5E9', 'emissive' => '#0EA5E9', 'emissiveIntensity' => 0.35, 'metalness' => 0.2, 'roughness' => 0.15]],
                        ['id' => 'uart_connector', 'name' => 'UART / Power Cable Port', 'shape' => 'box', 'dimensions' => [0.35, 0.18, 0.42], 'position' => [-2.95, 0.18, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.4, 'roughness' => 0.4]],
                        ['id' => 'bench_rail', 'name' => 'Ranging Bench Track', 'shape' => 'box', 'dimensions' => [6.6, 0.08, 1.6], 'position' => [0.8, 0.04, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.25, 'roughness' => 0.7]],
                        ['id' => 'target_obstacle', 'name' => 'Movable Target Obstacle', 'shape' => 'box', 'dimensions' => [0.22, 1.35, 1.15], 'position' => [1.5, 0.72, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EAB308', 'metalness' => 0.15, 'roughness' => 0.45]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_emit', 'node_id' => 'emitter_lens', 'label' => 'Laser Emitter Aperture', 'role' => 'Light Pulse Source', 'purpose' => 'Fires short collimated near-infrared light pulses along the beam axis.', 'position' => [-1.54, 0.78, -0.18]],
                        ['id' => 'hs_recv', 'node_id' => 'receiver_lens', 'label' => 'Photodiode Receiver Lens', 'role' => 'Return Echo Capture', 'purpose' => 'Collects reflected photons and stops the Time-of-Flight clock.', 'position' => [-1.54, 0.78, 0.20]],
                        ['id' => 'hs_turret', 'node_id' => 'lidar_body', 'label' => 'Optical Housing & Timing Core', 'role' => 'Signal Processing', 'purpose' => 'Calculates d = (c × t) ÷ 2 from nanosecond photon travel time.', 'position' => [-2.2, 0.92, 0]],
                        ['id' => 'hs_target', 'node_id' => 'target_obstacle', 'label' => 'Reflective Obstacle (Draggable)', 'role' => 'Measured Target', 'purpose' => 'Scatters laser light back to the receiver. Drag horizontally or use the slider.', 'position' => [1.5, 1.48, 0]],
                    ],
                    'simulation' => [
                        'mode' => 'pulse_roundtrip',
                        'medium' => 'light',
                        'emitter_node' => 'emitter_lens',
                        'receiver_node' => 'receiver_lens',
                        'target_node' => 'target_obstacle',
                        'turret_node' => 'lidar_ring',
                        'sensor_front_x' => -1.52,
                        'target_min_x' => -1.1,
                        'target_max_x' => 3.9,
                        'speed_mps' => 299792458,
                        'min_valid' => 0.10,
                        'max_valid' => 12.0,
                        'unit' => 'm',
                        'pulse_color' => '#22C55E',
                        'echo_color' => '#38BDF8',
                        'controls' => [
                            ['id' => 'distance_value', 'label' => 'Obstacle Distance', 'unit' => 'm', 'min' => 0.2, 'max' => 15.0, 'step' => 0.1, 'default' => 3.0],
                        ],
                        'steps' => [
                            ['title' => '1. Light Pulse Emission', 'description' => 'Laser diode emits a narrow light pulse and starts the Time-of-Flight timer (t = 0).'],
                            ['title' => '2. Target Reflection', 'description' => 'The laser pulse hits the obstacle at distance d and scatters photons back.'],
                            ['title' => '3. Photodiode Reception', 'description' => 'Receiver captures returning photons and records total round-trip time t.'],
                            ['title' => '4. Divide-by-2 Formula', 'description' => 'Because light covered distance 2d (round trip), distance = (c × t) ÷ 2.'],
                        ],
                    ],
                ],
            ];
        }

        if ($key === 'ultrasonic_hcsr04') {
            return [
                'title' => 'Ultrasonic Distance Sensor (HC-SR04) — Echo Ranging Lab',
                'subject' => 'Physics, Sensors & Embedded Robotics',
                'object_name' => 'Ultrasonic Distance Sensor (HC-SR04)',
                'variant_key' => 'ultrasonic_hcsr04',
                'object_category' => 'wave_ranging',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote . ' Rear comparator/driver ICs follow standard HC-SR04 layout.',
                'summary_explanation' => 'The HC-SR04 ultrasonic sensor measures contactless distance (2 cm – 400 cm) by emitting 40 kHz acoustic bursts from Transmitter (T) and timing reflected echoes returning to Receiver (R).',
                'working_principle' => 'A 10 µs TRIG pulse causes Transmitter (T) to emit an 8-cycle 40 kHz ultrasound wave (~343 m/s at 20°C). The wave hits a target and reflects back to Receiver (R). ECHO remains HIGH for the round-trip echo time t, giving one-way distance = (speed of sound × round-trip time) ÷ 2.',
                'learning_objectives' => [
                    'Identify the HC-SR04 Transmitter (T), Receiver (R), PCB timing crystal, and 4-pin header (VCC, TRIG, ECHO, GND).',
                    'Apply distance = (speed of sound × round-trip echo time) ÷ 2 (e.g., 50 cm → 2.92 ms at 343 m/s).',
                    'Observe minimum dead-zone (< 2 cm) and maximum range (> 400 cm) missing-echo states.',
                ],
                'example_application' => 'Contactless Sonar Ranging: Drag the reflective plate or slide distance to 50 cm to observe 2.92 ms echo timing, and test beyond 400 cm to see missing-echo handling.',
                'scene_spec' => [
                    'version' => '1.1',
                    'metadata' => [
                        'object_name' => 'Ultrasonic Distance Sensor (HC-SR04)',
                        'variant_key' => 'ultrasonic_hcsr04',
                        'category' => 'wave_ranging',
                        'simulation_disclaimer' => 'Educational Simulation: 40 kHz acoustic wave propagation is slowed visually for learning without claiming 343 m/s animation playback speed; calculations use real 343 m/s at ~20°C (50 cm → 2.92 ms).',
                        'camera' => ['position' => [1.8, 2.6, 5.2], 'target' => [0.6, 0.55, 0.0]],
                    ],
                    'geometry_nodes' => [
                        ['id' => 'sensor_stand', 'name' => 'Lab Mounting Bracket', 'shape' => 'box', 'dimensions' => [0.42, 0.95, 1.3], 'position' => [-2.42, 0.48, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.4, 'roughness' => 0.5]],
                        ['id' => 'hcsr04_pcb', 'name' => 'HC-SR04 Blue PCB', 'shape' => 'box', 'dimensions' => [0.12, 0.98, 2.15], 'position' => [-2.18, 0.85, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#0E5CAD', 'metalness' => 0.18, 'roughness' => 0.38]],
                        ['id' => 'tx_transducer', 'name' => 'Ultrasonic Transmitter (T)', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.36, 'radiusBottom' => 0.36, 'height' => 0.54], 'position' => [-1.85, 0.85, -0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.85, 'roughness' => 0.25]],
                        ['id' => 'tx_mesh', 'name' => 'Transmitter Acoustic Grille', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.30, 'radiusBottom' => 0.30, 'height' => 0.04], 'position' => [-1.57, 0.85, -0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#1E293B', 'metalness' => 0.45, 'roughness' => 0.65]],
                        ['id' => 'rx_transducer', 'name' => 'Ultrasonic Receiver (R)', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.36, 'radiusBottom' => 0.36, 'height' => 0.54], 'position' => [-1.85, 0.85, 0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.85, 'roughness' => 0.25]],
                        ['id' => 'rx_mesh', 'name' => 'Receiver Acoustic Grille', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.30, 'radiusBottom' => 0.30, 'height' => 0.04], 'position' => [-1.57, 0.85, 0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#1E293B', 'metalness' => 0.45, 'roughness' => 0.65]],
                        ['id' => 'hc_crystal', 'name' => '4.000 MHz Crystal Oscillator', 'shape' => 'box', 'dimensions' => [0.16, 0.22, 0.46], 'position' => [-2.04, 1.24, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.18]],
                        ['id' => 'hc_pins', 'name' => 'VCC / TRIG / ECHO / GND Pins', 'shape' => 'pin_row', 'dimensions' => ['count' => 4, 'spacing' => 0.16, 'radius' => 0.025, 'height' => 0.36], 'position' => [-2.18, 0.25, 0], 'rotation' => [0, 1.5708, 0], 'material' => ['color' => '#FACC15', 'metalness' => 0.85, 'roughness' => 0.25]],
                        ['id' => 'bench_rail', 'name' => 'Distance Calibration Track', 'shape' => 'box', 'dimensions' => [6.8, 0.08, 1.9], 'position' => [0.75, 0.04, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.2, 'roughness' => 0.72]],
                        ['id' => 'target_obstacle', 'name' => 'Movable Target Plate', 'shape' => 'box', 'dimensions' => [0.18, 1.45, 1.35], 'position' => [-0.45, 0.78, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F59E0B', 'metalness' => 0.18, 'roughness' => 0.42]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_tx', 'node_id' => 'tx_transducer', 'label' => 'Transmitter (T) — 40 kHz', 'role' => 'Acoustic Pulse Emitter', 'purpose' => 'Piezo cylinder transmitting 40 kHz ultrasonic sound bursts outward.', 'position' => [-1.85, 1.30, -0.56]],
                        ['id' => 'hs_rx', 'node_id' => 'rx_transducer', 'label' => 'Receiver (R) — Echo Detector', 'role' => 'Echo Sensor', 'purpose' => 'Captures reflected ultrasound returning from the target.', 'position' => [-1.85, 1.30, 0.56]],
                        ['id' => 'hs_pcb', 'node_id' => 'hcsr04_pcb', 'label' => 'PCB & 4 MHz Crystal', 'role' => 'Timing Control', 'purpose' => 'Generates 40 kHz carrier frequency and drives comparator/echo pulse timing.', 'position' => [-2.04, 1.48, 0]],
                        ['id' => 'hs_pins', 'node_id' => 'hc_pins', 'label' => '4-Pin Header (VCC, TRIG, ECHO, GND)', 'role' => 'Microcontroller Interface', 'purpose' => 'VCC = 5V, TRIG receives 10 µs pulse, ECHO outputs round-trip time.', 'position' => [-2.18, 0.15, 0.48]],
                        ['id' => 'hs_target', 'node_id' => 'target_obstacle', 'label' => 'Movable Target Surface', 'role' => 'Reflector Plate', 'purpose' => 'Drag or slide distance to inspect valid echo timing vs out-of-range states.', 'position' => [-0.45, 1.56, 0]],
                    ],
                    'simulation' => [
                        'mode' => 'pulse_roundtrip',
                        'medium' => 'sound',
                        'emitter_node' => 'tx_transducer',
                        'receiver_node' => 'rx_transducer',
                        'target_node' => 'target_obstacle',
                        'sensor_front_x' => -1.56,
                        'target_min_x' => -1.54,
                        'target_max_x' => 3.9,
                        'speed_mps' => 343.0,
                        'min_valid' => 2.0,
                        'max_valid' => 400.0,
                        'unit' => 'cm',
                        'pulse_color' => '#38BDF8',
                        'echo_color' => '#34D399',
                        'controls' => [
                            ['id' => 'distance_value', 'label' => 'Target Distance', 'unit' => 'cm', 'min' => 1, 'max' => 450, 'step' => 1, 'default' => 50],
                            ['id' => 'speed_of_sound', 'label' => 'Speed of Sound (~20°C = 343 m/s)', 'unit' => 'm/s', 'min' => 325, 'max' => 360, 'step' => 1, 'default' => 343],
                        ],
                        'steps' => [
                            ['title' => '1. Trigger & 40 kHz Burst', 'description' => 'Transmitter (T) fires an outgoing ultrasonic sound burst toward the target.'],
                            ['title' => '2. Surface Reflection', 'description' => 'Acoustic wavefront hits the target at distance d and reflects back.'],
                            ['title' => '3. Echo Reception', 'description' => 'Receiver (R) detects the returning echo and ends the ECHO timer.'],
                            ['title' => '4. Divide Round-Trip by 2', 'description' => 'Distance = (343 m/s × round-trip time) ÷ 2. At 50 cm, echo time ≈ 2.92 ms.'],
                        ],
                    ],
                ],
            ];
        }

        if ($key === 'recycling_sorting_robot') {
            return [
                'title' => 'Automated Recycling Sorting Robot Cell — Interactive Lab',
                'subject' => 'Robotics & Industrial Automation',
                'object_name' => 'Automated Recycling Sorting Robot',
                'variant_key' => 'recycling_sorting_robot',
                'object_category' => 'mechanics_actuators',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote . ' Dual articulated robotic arms, conveyor belt, and color-coded sorting bins are procedurally reconstructed from the reference industrial sorting photo; an authentic CAD/Sketchfab model can be imported via Sketchfab OAuth or custom .glb upload.',
                'summary_explanation' => 'An automated recycling sorting cell pairs overhead vision sensors and conveyor tracking with high-speed articulated robotic arms that pick recyclable bottles, cans, and paper items and place them into dedicated sorting bins.',
                'working_principle' => 'As mixed waste items travel along the conveyor belt, optical/AI cameras classify material type and conveyor coordinates. Each 6-axis industrial sorting arm computes inverse kinematics to swing its shoulder, extend its forearm gripper over the moving item, clamp securely, lift, rotate toward the matching material bin, and release.',
                'learning_objectives' => [
                    'Identify primary subsystems of a robotic recycling workcell (conveyor drive, optical classification zone, articulated shoulder/elbow arms, end-effector gripper, material bins).',
                    'Trace the automated pick-and-place kinematics loop during continuous conveyor operation.',
                ],
                'example_application' => 'Material Recovery Facility (MRF): Adjust conveyor belt speed to observe synchronized robotic arm pickup, swing trajectory, gripper release, and sorting throughput.',
                'scene_spec' => [
                    'version' => '1.1',
                    'metadata' => [
                        'object_name' => 'Automated Recycling Sorting Robot',
                        'variant_key' => 'recycling_sorting_robot',
                        'category' => 'mechanics_actuators',
                        'simulation_disclaimer' => 'Procedural Industrial Workcell Approximation: models dual articulated sorting arms, conveyor feed, and 4 color-coded sorting bins matched to the reference sorting photograph.',
                        'camera' => ['position' => [0.2, 3.8, 5.6], 'target' => [0, 0.75, 0]],
                    ],
                    'geometry_nodes' => [
                        // Conveyor Belt Frame & Moving Belt Track
                        ['id' => 'conveyor_frame', 'name' => 'Sorting Conveyor Frame', 'shape' => 'box', 'dimensions' => [6.6, 0.35, 1.35], 'position' => [0, 0.18, 0.55], 'rotation' => [0, 0, 0], 'material' => ['color' => '#475569', 'metalness' => 0.45, 'roughness' => 0.5]],
                        ['id' => 'conveyor_surface', 'name' => 'Conveyor Belt Surface', 'shape' => 'box', 'dimensions' => [6.4, 0.04, 1.1], 'position' => [0, 0.38, 0.55], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.15, 'roughness' => 0.85]],
                        // Four Color-Coded Bins (Green, Yellow, Blue, Orange — matching uploaded photo!)
                        ['id' => 'bin_green', 'name' => 'Glass Bin (Green)', 'shape' => 'box', 'dimensions' => [0.85, 0.72, 0.75], 'position' => [-2.1, 0.36, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#16A34A', 'metalness' => 0.1, 'roughness' => 0.5]],
                        ['id' => 'bin_yellow', 'name' => 'Metal Cans Bin (Yellow)', 'shape' => 'box', 'dimensions' => [0.85, 0.72, 0.75], 'position' => [-0.7, 0.36, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EAB308', 'metalness' => 0.1, 'roughness' => 0.5]],
                        ['id' => 'bin_blue', 'name' => 'Paper Bin (Blue)', 'shape' => 'box', 'dimensions' => [0.85, 0.72, 0.75], 'position' => [0.7, 0.36, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#2563EB', 'metalness' => 0.1, 'roughness' => 0.5]],
                        ['id' => 'bin_orange', 'name' => 'Plastics Bin (Orange)', 'shape' => 'box', 'dimensions' => [0.85, 0.72, 0.75], 'position' => [2.1, 0.36, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EA580C', 'metalness' => 0.1, 'roughness' => 0.5]],
                        // Robotic Arm 1 (Left Yellow/Orange Industrial Arm)
                        ['id' => 'arm1_base', 'name' => 'Robot Arm 1 Base Pedestal', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.34, 'radiusBottom' => 0.42, 'height' => 0.42], 'position' => [-1.45, 0.21, -1.75], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.55, 'roughness' => 0.4]],
                        ['id' => 'arm1_boom', 'name' => 'Robot Arm 1 Articulated Boom', 'shape' => 'box', 'dimensions' => [0.34, 1.55, 0.34], 'position' => [-1.45, 1.15, -1.55], 'rotation' => [0.32, 0, 0], 'material' => ['color' => '#F59E0B', 'metalness' => 0.35, 'roughness' => 0.32]],
                        ['id' => 'arm1_forearm', 'name' => 'Robot Arm 1 Forearm', 'shape' => 'box', 'dimensions' => [0.24, 0.24, 1.45], 'position' => [-1.45, 1.72, -0.65], 'rotation' => [0.15, 0, 0], 'material' => ['color' => '#F59E0B', 'metalness' => 0.35, 'roughness' => 0.32]],
                        ['id' => 'arm1_gripper', 'name' => 'Parallel Jaw Gripper 1', 'shape' => 'box', 'dimensions' => [0.32, 0.28, 0.18], 'position' => [-1.45, 1.45, 0.15], 'rotation' => [0, 0, 0], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.85, 'roughness' => 0.22]],
                        // Robotic Arm 2 (Right Industrial Sorting Arm)
                        ['id' => 'arm2_base', 'name' => 'Robot Arm 2 Base Pedestal', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.34, 'radiusBottom' => 0.42, 'height' => 0.42], 'position' => [1.45, 0.21, -1.75], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.55, 'roughness' => 0.4]],
                        ['id' => 'arm2_boom', 'name' => 'Robot Arm 2 Articulated Boom', 'shape' => 'box', 'dimensions' => [0.34, 1.65, 0.34], 'position' => [1.45, 1.20, -1.52], 'rotation' => [0.35, 0, 0], 'material' => ['color' => '#F59E0B', 'metalness' => 0.35, 'roughness' => 0.32]],
                        ['id' => 'arm2_forearm', 'name' => 'Robot Arm 2 Forearm', 'shape' => 'box', 'dimensions' => [0.24, 0.24, 1.55], 'position' => [1.45, 1.82, -0.58], 'rotation' => [0.18, 0, 0], 'material' => ['color' => '#F59E0B', 'metalness' => 0.35, 'roughness' => 0.32]],
                        ['id' => 'arm2_gripper', 'name' => 'Parallel Jaw Gripper 2', 'shape' => 'box', 'dimensions' => [0.32, 0.28, 0.18], 'position' => [1.45, 1.50, 0.25], 'rotation' => [0, 0, 0], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.85, 'roughness' => 0.22]],
                        // Moving sorted recyclable bottle item
                        ['id' => 'recyclable_item', 'name' => 'Recyclable Bottle / Can Item', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.14, 'radiusBottom' => 0.16, 'height' => 0.46], 'position' => [-2.4, 0.63, 0.55], 'rotation' => [0, 0, 0], 'material' => ['color' => '#10B981', 'emissive' => '#10B981', 'emissiveIntensity' => 0.15]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_belt', 'node_id' => 'conveyor_surface', 'label' => 'Motorized Conveyor Feed', 'role' => 'Infeed Transport', 'purpose' => 'Carries mixed recyclables steadily beneath overhead identification cameras into arm reach.', 'position' => [0, 0.55, 0.55]],
                        ['id' => 'hs_arm1', 'node_id' => 'arm1_boom', 'label' => 'Articulated Sorting Arm (6-Axis)', 'role' => 'Pick & Place Actuator', 'purpose' => 'Servo-driven shoulder/elbow linkage calculates inverse kinematics to intercept moving items.', 'position' => [-1.45, 1.85, -1.25]],
                        ['id' => 'hs_grip', 'node_id' => 'arm1_gripper', 'label' => 'Pneumatic / Servo Gripper', 'role' => 'End Effector', 'purpose' => 'Grasps glass bottles, cans, or plastics without crushing and releases over the matching bin.', 'position' => [-1.45, 1.55, 0.25]],
                        ['id' => 'hs_bins', 'node_id' => 'bin_green', 'label' => 'Color-Coded Sorting Bins', 'role' => 'Separated Material Output', 'purpose' => 'Segregates recovered streams (Glass, Metal, Paper, Plastics) for clean reprocessing.', 'position' => [-0.7, 0.88, -0.82]],
                    ],
                    'simulation' => [
                        'mode' => 'robotic_sorting',
                        'controls' => [
                            ['id' => 'belt_speed', 'label' => 'Conveyor & Cycle Speed', 'unit' => '%', 'min' => 40, 'max' => 200, 'step' => 20, 'default' => 100],
                        ],
                        'steps' => [
                            ['title' => '1. Conveyor Infeed', 'description' => 'Recyclable item advances along the belt toward the vision pickup zone.'],
                            ['title' => '2. Optical Material Detection', 'description' => 'Vision system identifies material type (Glass/Metal/Plastic) and coordinates.'],
                            ['title' => '3. Arm Swing & Gripper Pickup', 'description' => 'Articulated robotic boom lowers gripper over the belt item and lifts it smoothly.'],
                            ['title' => '4. Bin Placement', 'description' => 'Arm rotates back over the color-matched sorting bin and releases the item.'],
                        ],
                    ],
                ],
            ];
        }

        if ($key === 'dc_electric_motor') {
            return self::synthesizeDomainLesson(
                'Brushed DC Electric Motor',
                'mechanics_actuators',
                'Electromagnetism & Actuators',
                $context,
                [
                    'variant_key' => 'dc_electric_motor',
                    'reconstruction_mode' => 'verified_procedural_blueprint',
                    'summary' => 'A brushed DC electric motor converts direct-current electrical energy into continuous rotational mechanical torque using Lorentz forces between stator magnets and rotor windings.',
                    'working' => 'Current flows through carbon brushes and a split-ring commutator into copper armature windings inside a magnetic stator field, reversing polarity each half-turn to sustain continuous torque.',
                ]
            );
        }

        if ($key === 'compound_microscope') {
            return self::synthesizeDomainLesson(
                'Compound Optical Microscope',
                'optical_imaging',
                'Optics & Biology Lab',
                $context,
                [
                    'variant_key' => 'compound_microscope',
                    'reconstruction_mode' => 'verified_procedural_blueprint',
                    'summary' => 'A compound microscope uses objective and eyepiece converging lens systems to produce magnified images of microscopic specimens.',
                    'working' => 'Light passes through the specimen stage into the objective lens to form a real magnified image, then through the eyepiece lens (M_total = M_obj × M_eye).',
                ]
            );
        }

        return null;
    }

    public static function synthesizeGeneralLesson(string $objectName, array $context = []): array
    {
        $cleanName = trim($objectName) ?: 'Educational Object';
        $category = self::classifyDomain($cleanName, $context);
        $subject = self::inferSubject($category);
        return self::synthesizeDomainLesson($cleanName, $category, $subject, $context);
    }

    public static function classifyDomain(string $name, array $context = []): string
    {
        $explicitCat = strtolower(trim((string) ($context['category'] ?? '')));
        $validCats = [
            'electronics', 'optics_ranging', 'optical_imaging', 'wave_ranging',
            'mechanics_actuators', 'fluid_thermal', 'biology_anatomy',
            'earth_science', 'chemistry_lab', 'general_conceptual',
        ];
        if (in_array($explicitCat, $validCats, true)) {
            return $explicitCat;
        }

        $text = strtolower($name . ' ' . ($context['teacher_hint'] ?? ''));

        if (preg_match('/(robot|arm|conveyor|motor|turbine|generator|dynamo|gear|pulley|fan|windmill|rotor|centrifuge|pendulum|engine|flywheel|crank|lever)/i', $text)) {
            return 'mechanics_actuators';
        }
        if (preg_match('/(microscope|telescope|prism|lens|spectrometer|periscope|camera|projector|mirror|diffraction|refract)/i', $text)) {
            return 'optical_imaging';
        }
        if (preg_match('/(sonar|ultrasonic|radar|lidar|echolocat|doppler|antenna)/i', $text)) {
            return 'wave_ranging';
        }
        if (preg_match('/(circuit|sensor|ir\s|infrared|pir|resistor|capacitor|inductor|transformer|solenoid|breadboard|relay|transistor|diode|led|battery|solar|voltmeter|ammeter|oscilloscope|esp32|raspberry|arduino|board|chip|pcb|ic)/i', $text)) {
            return 'electronics';
        }
        if (preg_match('/(hydraulic|piston|pump|valve|pressure|distill|condens|boiler|venturi|siphon|barometer|calorimeter|manometer|heat|steam|fluid|cylinder)/i', $text)) {
            return 'fluid_thermal';
        }
        if (preg_match('/(heart|lung|brain|cell|chloroplast|leaf|plant|flower|kidney|neuron|ear|eye|dna|ribosome|mitochondria|blood|anatomy|skeleton|organ)/i', $text)) {
            return 'biology_anatomy';
        }
        if (preg_match('/(volcano|tectonic|earth|fault|glacier|aquifer|water cycle|erosion|strata|geology|rock|atmosphere|weather|eclipse|planet|orbit)/i', $text)) {
            return 'earth_science';
        }
        if (preg_match('/(beaker|flask|bunsen|titration|burette|electrolysis|atom|molecule|reaction|acid|catalyst|burner)/i', $text)) {
            return 'chemistry_lab';
        }

        return 'general_conceptual';
    }

    private static function inferSubject(string $category): string
    {
        $map = [
            'electronics' => 'Electronics & Embedded Systems',
            'optics_ranging' => 'Optics & Range Sensing',
            'optical_imaging' => 'Optics & Instrumentation',
            'wave_ranging' => 'Physics & Wave Propagation',
            'mechanics_actuators' => 'Mechanics & Robotics',
            'fluid_thermal' => 'Fluid Mechanics & Thermodynamics',
            'biology_anatomy' => 'Biology & Life Sciences',
            'earth_science' => 'Earth & Environmental Science',
            'chemistry_lab' => 'Chemistry & Laboratory Science',
            'general_conceptual' => 'Applied Science & Engineering',
        ];
        return $map[$category] ?? 'STEM Education';
    }

    private static function synthesizeDomainLesson(
        string $objectName,
        string $category,
        string $subject,
        array $context = [],
        array $overrides = []
    ): array {
        $primaryHex = $context['dominant_color'] ?? '#2563EB';
        $accentHex = $context['accent_color'] ?? '#0EA5E9';
        $photoAssetId = $context['primary_asset_id'] ?? null;
        $needsConfirm = !empty($context['needs_confirmation']);
        $wikiSummary = trim((string) ($context['external_summary'] ?? ''));

        $approxNote = $needsConfirm
            ? 'Identification/variant requires teacher confirmation. Showing an editable domain approximation rather than substituting an unrelated model.'
            : 'Single-view procedural 3D approximation generated for interactive inspection and working-principle study; teachers may also attach a verified Sketchfab or custom .glb/.gltf model.';

        switch ($category) {
            case 'mechanics_actuators':
                $nodes = [
                    ['id' => 'base_plinth', 'name' => 'Apparatus Frame Base', 'shape' => 'box', 'dimensions' => [3.2, 0.22, 1.8], 'position' => [0, 0.11, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.4, 'roughness' => 0.5]],
                    ['id' => 'stator_shell', 'name' => 'Housing / Stator Frame', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.85, 'radiusBottom' => 0.85, 'height' => 1.65], 'position' => [-0.35, 1.05, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => $primaryHex, 'metalness' => 0.5, 'roughness' => 0.35, 'transparent' => true, 'opacity' => 0.65]],
                    ['id' => 'field_coil_top', 'name' => 'Primary Field / Actuator Element', 'shape' => 'box', 'dimensions' => [1.3, 0.28, 0.72], 'position' => [-0.35, 1.72, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#B45309', 'metalness' => 0.65, 'roughness' => 0.32]],
                    ['id' => 'rotor_shaft', 'name' => 'Rotating Drive Shaft', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.10, 'radiusBottom' => 0.10, 'height' => 2.95], 'position' => [0.20, 1.05, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.18]],
                    ['id' => 'rotor_core', 'name' => 'Rotating Rotor / Core', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.48, 'radiusBottom' => 0.48, 'height' => 1.05], 'position' => [-0.35, 1.05, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#F59E0B', 'metalness' => 0.72, 'roughness' => 0.28]],
                    ['id' => 'rotor_fin_1', 'name' => 'Blade / Bucket Segment A', 'shape' => 'box', 'dimensions' => [0.12, 0.92, 0.28], 'position' => [1.35, 1.05, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $accentHex, 'metalness' => 0.4, 'roughness' => 0.3]],
                    ['id' => 'rotor_fin_2', 'name' => 'Blade / Bucket Segment B', 'shape' => 'box', 'dimensions' => [0.12, 0.28, 0.92], 'position' => [1.35, 1.05, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $accentHex, 'metalness' => 0.4, 'roughness' => 0.3]],
                    ['id' => 'terminal_block', 'name' => 'Input Energy Interface', 'shape' => 'box', 'dimensions' => [0.5, 0.32, 0.42], 'position' => [-1.25, 0.38, 0.55], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.2, 'roughness' => 0.6]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Reference View', 'shape' => 'photo_panel', 'dimensions' => [1.2, 0.9, 0.04], 'position' => [-1.25, 0.85, -0.78], 'rotation' => [0, 0.35, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_input', 'node_id' => 'terminal_block', 'label' => 'Input Energy Feed', 'role' => 'Supply Stage', 'purpose' => 'Supplies driving electrical/fluid energy.', 'position' => [-1.25, 0.68, 0.55]],
                    ['id' => 'hs_stator', 'node_id' => 'stator_shell', 'label' => 'Stationary Housing', 'role' => 'Support Frame', 'purpose' => 'Maintains stator reaction torque and alignment.', 'position' => [-0.35, 1.98, 0]],
                    ['id' => 'hs_rotor', 'node_id' => 'rotor_core', 'label' => 'Rotating Rotor Core', 'role' => 'Torque Conversion', 'purpose' => 'Converts input power into continuous angular momentum.', 'position' => [-0.35, 1.38, 0.52]],
                    ['id' => 'hs_shaft', 'node_id' => 'rotor_fin_1', 'label' => 'Output Shaft & Load', 'role' => 'Mechanical Output', 'purpose' => 'Delivers usable RPM and mechanical power (P = τ × ω).', 'position' => [1.35, 1.62, 0]],
                ];
                $simulation = [
                    'mode' => 'rotary_mechanical',
                    'rotating_nodes' => ['rotor_core', 'rotor_shaft', 'rotor_fin_1', 'rotor_fin_2'],
                    'rotation_axis' => 'x',
                    'flow_path' => [[-1.25, 0.45, 0.55], [-0.95, 1.05, 0.45], [-0.35, 1.35, 0.0], [0.45, 1.05, 0.0], [1.35, 1.05, 0.0]],
                    'controls' => [
                        ['id' => 'drive_input', 'label' => 'Input Drive Power', 'unit' => 'V', 'min' => 0, 'max' => 24, 'step' => 1, 'default' => 12],
                        ['id' => 'mechanical_load', 'label' => 'Mechanical Load Factor', 'unit' => 'x', 'min' => 1, 'max' => 5, 'step' => 0.5, 'default' => 1.5],
                    ],
                    'steps' => [
                        ['title' => '1. Energy Supply', 'description' => "Input excitation enters {$objectName}."],
                        ['title' => '2. Torque Generation', 'description' => 'Active rotor converts input force into continuous rotational torque.'],
                        ['title' => '3. Mechanical Output', 'description' => 'Output shaft speed equilibrates against the load slider.'],
                    ],
                ];
                $summary = $overrides['summary'] ?? ($wikiSummary ?: "{$objectName} converts input power into continuous rotational motion and mechanical work.");
                $working = $overrides['working'] ?? "Input power drives the active rotor of {$objectName} inside its housing frame, outputting measurable RPM and torque (P = τ × ω).";
                break;

            case 'optical_imaging':
                $nodes = [
                    ['id' => 'optical_base', 'name' => 'Optical Bench & Stand', 'shape' => 'box', 'dimensions' => [4.4, 0.20, 1.5], 'position' => [0, 0.10, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.35, 'roughness' => 0.55]],
                    ['id' => 'light_source', 'name' => 'Illuminator Source', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.28, 'radiusBottom' => 0.32, 'height' => 0.42], 'position' => [-1.65, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#FDE047', 'emissive' => '#FACC15', 'emissiveIntensity' => 0.65]],
                    ['id' => 'specimen_stage', 'name' => 'Specimen Stage', 'shape' => 'box', 'dimensions' => [0.12, 1.05, 0.95], 'position' => [-0.85, 0.85, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#475569', 'metalness' => 0.4, 'roughness' => 0.4]],
                    ['id' => 'objective_lens', 'name' => 'Objective Lens', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.42, 'radiusBottom' => 0.42, 'height' => 0.18], 'position' => [0.05, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#38BDF8', 'metalness' => 0.1, 'roughness' => 0.08, 'transparent' => true, 'opacity' => 0.7]],
                    ['id' => 'optic_tube', 'name' => 'Optical Barrel', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.46, 'radiusBottom' => 0.46, 'height' => 2.15], 'position' => [0.55, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#0F172A', 'metalness' => 0.45, 'roughness' => 0.35, 'transparent' => true, 'opacity' => 0.42]],
                    ['id' => 'eyepiece_lens', 'name' => 'Eyepiece Lens', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.32, 'radiusBottom' => 0.32, 'height' => 0.16], 'position' => [1.55, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#0284C7', 'metalness' => 0.15, 'roughness' => 0.1, 'transparent' => true, 'opacity' => 0.78]],
                    ['id' => 'image_plane', 'name' => 'Image Plane', 'shape' => 'box', 'dimensions' => [0.08, 1.1, 1.1], 'position' => [2.05, 0.85, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.1, 'roughness' => 0.5]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Reference View', 'shape' => 'photo_panel', 'dimensions' => [1.1, 0.85, 0.04], 'position' => [-1.6, 0.72, -0.78], 'rotation' => [0, 0.25, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_src', 'node_id' => 'light_source', 'label' => 'Light Source', 'role' => 'Illumination', 'purpose' => 'Sends light rays through the specimen stage.', 'position' => [-1.65, 1.25, 0]],
                    ['id' => 'hs_obj', 'node_id' => 'objective_lens', 'label' => 'Objective Lens', 'role' => 'Primary Refraction', 'purpose' => 'Forms enlarged real image inside barrel.', 'position' => [0.05, 1.38, 0]],
                    ['id' => 'hs_eye', 'node_id' => 'eyepiece_lens', 'label' => 'Eyepiece Optic', 'role' => 'Secondary Magnification', 'purpose' => 'Produces magnified virtual image (M_total = M_obj × M_eye).', 'position' => [1.55, 1.28, 0]],
                ];
                $simulation = [
                    'mode' => 'optical_rays',
                    'lens_node' => 'objective_lens',
                    'flow_path' => [[-1.55, 0.85, 0], [-0.85, 1.05, 0], [0.05, 1.08, 0], [0.85, 0.85, 0], [1.55, 0.70, 0], [2.02, 0.70, 0]],
                    'controls' => [
                        ['id' => 'magnification', 'label' => 'Objective Magnification', 'unit' => 'x', 'min' => 4, 'max' => 100, 'step' => 2, 'default' => 40],
                    ],
                    'steps' => [
                        ['title' => '1. Illumination', 'description' => 'Light traverses the sample on the stage.'],
                        ['title' => '2. Objective Refraction', 'description' => 'Objective glass bends light rays through focal point.'],
                        ['title' => '3. Eyepiece Projection', 'description' => 'Eyepiece enlarges final virtual image onto detector/eye.'],
                    ],
                ];
                $summary = $overrides['summary'] ?? ($wikiSummary ?: "{$objectName} refracts light rays through optical lens elements for precision imaging.");
                $working = $overrides['working'] ?? 'Rays refract across primary objective and ocular lenses (M_total = M_obj × M_eye).';
                break;

            case 'electronics':
                $nodes = [
                    ['id' => 'pcb', 'name' => 'Main Circuit PCB', 'shape' => 'box', 'dimensions' => [3.2, 0.14, 2.1], 'position' => [0, 0.07, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $primaryHex ?: '#0F766E', 'metalness' => 0.18, 'roughness' => 0.42]],
                    ['id' => 'input_port', 'name' => 'Input Power / Signal Terminal', 'shape' => 'box', 'dimensions' => [0.55, 0.36, 0.55], 'position' => [-1.32, 0.32, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#94A3B8', 'metalness' => 0.8, 'roughness' => 0.25]],
                    ['id' => 'control_ic', 'name' => 'Active Semiconductor Stage', 'shape' => 'box', 'dimensions' => [1.1, 0.22, 0.78], 'position' => [0, 0.25, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#18181B', 'metalness' => 0.25, 'roughness' => 0.45]],
                    ['id' => 'passive_comp', 'name' => 'Regulation Stage', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.18, 'radiusBottom' => 0.18, 'height' => 0.48], 'position' => [-0.62, 0.38, -0.58], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1D4ED8', 'metalness' => 0.35, 'roughness' => 0.35]],
                    ['id' => 'output_load', 'name' => 'Output Stage', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.24], 'position' => [1.28, 0.38, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#22C55E', 'emissive' => '#22C55E', 'emissiveIntensity' => 0.15, 'transparent' => true, 'opacity' => 0.9]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Reference Photo', 'shape' => 'photo_panel', 'dimensions' => [1.4, 1.0, 0.04], 'position' => [0, 0.95, -1.12], 'rotation' => [0, 0, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_in', 'node_id' => 'input_port', 'label' => 'Input Terminal', 'role' => 'Supply Input', 'purpose' => 'Receives DC voltage and signal.', 'position' => [-1.32, 0.68, 0]],
                    ['id' => 'hs_ic', 'node_id' => 'control_ic', 'label' => 'Active IC Core', 'role' => 'Processing', 'purpose' => 'Modulates or regulates circuit current.', 'position' => [0, 0.56, 0]],
                    ['id' => 'hs_out', 'node_id' => 'output_load', 'label' => 'Output Load', 'role' => 'Circuit Output', 'purpose' => 'Shows active electrical load (I = V ÷ R).', 'position' => [1.28, 0.74, 0]],
                ];
                $simulation = [
                    'mode' => 'circuit_flow',
                    'led_nodes' => ['output_load'],
                    'signal_path' => [[-1.32, 0.35, 0], [-0.62, 0.42, -0.58], [0, 0.36, 0], [1.28, 0.38, 0], [0.65, 0.22, 0.62], [-1.32, 0.22, 0.62]],
                    'controls' => [
                        ['id' => 'supply_voltage', 'label' => 'Supply Voltage (V)', 'unit' => 'V', 'min' => 1, 'max' => 12, 'step' => 0.5, 'default' => 5],
                        ['id' => 'load_resistance', 'label' => 'Effective Load Resistance (R)', 'unit' => 'Ω', 'min' => 100, 'max' => 1000, 'step' => 50, 'default' => 250],
                    ],
                    'steps' => [
                        ['title' => '1. Voltage Applied', 'description' => "Input voltage enters {$objectName}."],
                        ['title' => '2. Signal Conditioning', 'description' => 'Active stage modulates current flow.'],
                        ['title' => '3. Output Delivery', 'description' => 'Current drives load proportional to I = V ÷ R.'],
                    ],
                ];
                $summary = $wikiSummary ?: "{$objectName} processes electrical voltage and current along controlled conductive pathways.";
                $working = "Applying voltage across {$objectName} drives charge flow obeying Ohm's Law (I = V / R) and Power P = V × I.";
                break;

            default:
                $flowColor = $category === 'biology_anatomy' ? '#EF4444' : ($category === 'earth_science' ? '#F97316' : '#38BDF8');
                $nodes = [
                    ['id' => 'pedestal_base', 'name' => 'Analytical Base Platform', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 1.55, 'radiusBottom' => 1.70, 'height' => 0.18], 'position' => [0, 0.09, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.3, 'roughness' => 0.6]],
                    ['id' => 'primary_body', 'name' => "{$objectName} Primary Assembly", 'shape' => 'box', 'dimensions' => [1.95, 1.35, 0.55], 'position' => [0, 0.92, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $primaryHex, 'metalness' => 0.25, 'roughness' => 0.45]],
                    ['id' => 'input_module', 'name' => 'Input / Excitation Interface', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.22, 'radiusBottom' => 0.22, 'height' => 0.58], 'position' => [-1.18, 0.92, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#38BDF8', 'metalness' => 0.45, 'roughness' => 0.3]],
                    ['id' => 'active_element', 'name' => 'Functional Mechanism Zone', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.32], 'position' => [0, 0.92, 0.38], 'rotation' => [0, 0, 0], 'material' => ['color' => $accentHex, 'emissive' => $accentHex, 'emissiveIntensity' => 0.25]],
                    ['id' => 'output_module', 'name' => 'Output Stage', 'shape' => 'box', 'dimensions' => [0.42, 0.48, 0.42], 'position' => [1.18, 0.92, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#10B981', 'metalness' => 0.3, 'roughness' => 0.35]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Source View', 'shape' => 'photo_panel', 'dimensions' => [1.85, 1.25, 0.04], 'position' => [0, 0.92, 0.30], 'rotation' => [0, 0, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_input', 'node_id' => 'input_module', 'label' => 'Input Interface', 'role' => 'Initial Stimulus', 'purpose' => 'Where energy, force, or signal enters.', 'position' => [-1.18, 1.32, 0]],
                    ['id' => 'hs_core', 'node_id' => 'active_element', 'label' => 'Active Core', 'role' => 'Process Conversion', 'purpose' => "Demonstrates functional transformation in {$objectName}.", 'position' => [0, 1.40, 0.42]],
                    ['id' => 'hs_output', 'node_id' => 'output_module', 'label' => 'Observable Output', 'role' => 'Final Result', 'purpose' => 'Displays resulting output response.', 'position' => [1.18, 1.32, 0]],
                ];
                $simulation = [
                    'mode' => 'process_flow',
                    'pulse_node' => 'active_element',
                    'particle_color' => $flowColor,
                    'flow_path' => [[-1.35, 0.92, 0.25], [-0.45, 0.92, 0.35], [0, 0.92, 0.42], [0.55, 0.92, 0.35], [1.22, 0.92, 0.25]],
                    'controls' => [
                        ['id' => 'process_intensity', 'label' => 'Process Rate', 'unit' => '%', 'min' => 25, 'max' => 200, 'step' => 25, 'default' => 100],
                    ],
                    'steps' => [
                        ['title' => '1. Input Stage', 'description' => "Input enters {$objectName}."],
                        ['title' => '2. Active Transformation', 'description' => 'Core stage processes energy/material along pathway.'],
                        ['title' => '3. Output Stage', 'description' => 'Observe output response as process rate varies.'],
                    ],
                ];
                $summary = $wikiSummary ?: "{$objectName} — photo-guided educational 3D approximation generated for interactive inspection.";
                $working = "Play Simulation illustrates Input → Mechanism → Output transfer for {$objectName}. Teachers can connect Sketchfab OAuth or upload a .glb model for exact custom CAD geometry.";
                break;
        }

        return [
            'title' => "{$objectName} — Interactive 3D Working Lab",
            'subject' => $subject,
            'object_name' => $objectName,
            'variant_key' => $overrides['variant_key'] ?? $category,
            'object_category' => $category,
            'reconstruction_mode' => $overrides['reconstruction_mode'] ?? 'general_domain_synthesizer',
            'is_approximation' => true,
            'approximation_note' => $approxNote,
            'summary_explanation' => $summary,
            'working_principle' => $working,
            'learning_objectives' => [
                "Inspect the spatial components and educational purpose of {$objectName} in 3D.",
                'Observe active working-principle transfer during simulation playback.',
                'Adjust interactive parameters to verify causal behavior.',
            ],
            'example_application' => "Interactive Concept Demo: Switch to Play Simulation mode, inspect hotspots, and adjust controls for {$objectName}.",
            'scene_spec' => [
                'version' => '1.1',
                'metadata' => [
                    'object_name' => $objectName,
                    'variant_key' => $overrides['variant_key'] ?? $category,
                    'category' => $category,
                    'simulation_disclaimer' => 'Educational Approximation: geometry and visual timing are adapted for interactive understanding; teachers can import a verified Sketchfab glTF/GLB or custom .glb/.gltf asset.',
                    'camera' => ['position' => [0.5, 2.4, 4.4], 'target' => [0, 0.85, 0]],
                ],
                'geometry_nodes' => $nodes,
                'hotspots' => $hotspots,
                'simulation' => $simulation,
            ],
        ];
    }
}
