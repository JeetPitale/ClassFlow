<?php
/**
 * 3D Learning Blueprint & General Semantic Scene Synthesizer
 *
 * Provides:
 * 1. Optional verified reference blueprints for high-detail STEM hardware
 *    (Arduino Uno R3, LiDAR sensor, Ultrasonic HC-SR04, DC Motor, Microscope).
 * 2. A runtime general-purpose semantic scene & simulation synthesizer that
 *    creates authentic 3D geometry, materials, hotspots, equations, and
 *    working-principle animations for ANY previously unseen educational object.
 */

class Learning3dBlueprintLibrary
{
    /**
     * Match against the optional verified template registry.
     * Returns null when the object should use the general-purpose synthesizer.
     */
    public static function matchRegistryKey(string $query): ?string
    {
        $q = strtolower(trim($query));
        if ($q === '') {
            return null;
        }

        if (strpos($q, 'ultrasonic') !== false || strpos($q, 'hc-sr04') !== false || strpos($q, 'hcsr04') !== false || strpos($q, 'sonar range') !== false) {
            return 'ultrasonic_hcsr04';
        }
        if (strpos($q, 'lidar') !== false || strpos($q, 'rplidar') !== false || strpos($q, 'time-of-flight laser') !== false || strpos($q, 'laser rangefinder') !== false) {
            return 'lidar_sensor';
        }
        if (strpos($q, 'arduino') !== false || strpos($q, 'uno r3') !== false || strpos($q, 'atmega328') !== false) {
            return 'arduino_uno_r3';
        }
        if (strpos($q, 'dc motor') !== false || strpos($q, 'electric motor') !== false || strpos($q, 'brushed motor') !== false) {
            return 'dc_electric_motor';
        }
        if (strpos($q, 'microscope') !== false) {
            return 'compound_microscope';
        }

        return null;
    }

    /**
     * Build a complete lesson specification for a verified template key.
     */
    public static function getVerifiedLessonSpec(string $key, array $context = []): ?array
    {
        $singleViewNote = ($context['photo_count'] ?? 1) <= 1
            ? 'Single-view photo upload supplemented with verified educational 3D reference geometry; occluded side/rear surfaces follow standard component layout.'
            : 'Multi-view photos supplemented with verified educational 3D reference geometry.';

        if ($key === 'arduino_uno_r3') {
            return [
                'title' => 'Arduino Uno R3 — Digital Output & Microcontroller Lab',
                'subject' => 'Embedded Systems & Electronics',
                'object_name' => 'Arduino Uno R3',
                'object_category' => 'electronics',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote,
                'summary_explanation' => 'The Arduino Uno R3 is an open-source microcontroller development board built around the ATmega328P processor. It reads digital and analog inputs, executes uploaded C/C++ instructions in a continuous loop, and controls output devices such as LEDs, sensors, and actuators.',
                'working_principle' => 'Input → Program → Output: A sketch compiled on a host computer enters through the USB-to-serial bridge into the ATmega328P flash memory. During execution, the CPU toggles Pin D13 between HIGH (5 V) and LOW (0 V), driving current through a 220 Ω current-limiting resistor to light an external LED before returning to Ground (GND).',
                'learning_objectives' => [
                    'Identify major functional blocks of the Arduino Uno R3 (USB interface, power regulation, ATmega328P MCU, digital I/O, and analog inputs).',
                    'Trace the complete Input → Program → Output loop in a microcontroller circuit.',
                    'Understand how pinMode(), digitalWrite(), and delay() govern digital output timing and current flow.',
                ],
                'example_application' => 'Virtual Pin 13 LED Blink Lab: A virtual LED wired in series with a 220 Ω resistor turns ON when digitalWrite(13, HIGH) outputs 5 V and turns OFF when digitalWrite(13, LOW) drops to 0 V.',
                'scene_spec' => [
                    'version' => '1.0',
                    'metadata' => [
                        'object_name' => 'Arduino Uno R3',
                        'category' => 'electronics',
                        'simulation_disclaimer' => 'Educational Simulation: illustrates Input → Program → Output logic and simplified Pin 13 LED current path at classroom observation speed.',
                        'camera' => ['position' => [0.4, 4.4, 4.6], 'target' => [0.2, 0.2, 0.0]],
                    ],
                    'geometry_nodes' => [
                        // Main Teal PCB
                        ['id' => 'pcb_base', 'name' => 'Uno R3 PCB', 'shape' => 'box', 'dimensions' => [3.45, 0.14, 2.68], 'position' => [0, 0.07, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#00878F', 'metalness' => 0.15, 'roughness' => 0.42]],
                        // USB Type-B Connector
                        ['id' => 'usb_port', 'name' => 'USB Type-B Port', 'shape' => 'box', 'dimensions' => [0.76, 0.52, 0.62], 'position' => [-1.52, 0.40, -0.66], 'rotation' => [0, 0, 0], 'material' => ['color' => '#D4DAE0', 'metalness' => 0.88, 'roughness' => 0.22]],
                        // USB-Serial Bridge Chip ATmega16U2
                        ['id' => 'usb_serial_ic', 'name' => 'ATmega16U2 USB-Serial Bridge', 'shape' => 'box', 'dimensions' => [0.34, 0.08, 0.34], 'position' => [-0.88, 0.18, -0.62], 'rotation' => [0, 0.785, 0], 'material' => ['color' => '#1F242B', 'metalness' => 0.2, 'roughness' => 0.5]],
                        // Barrel Power Jack 7-12V
                        ['id' => 'power_jack', 'name' => 'Barrel Power Jack (7-12V)', 'shape' => 'box', 'dimensions' => [0.72, 0.52, 0.48], 'position' => [-1.50, 0.40, 0.86], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1C1F24', 'metalness' => 0.1, 'roughness' => 0.65]],
                        // Voltage Regulator AMS1117
                        ['id' => 'voltage_reg', 'name' => '5V Voltage Regulator', 'shape' => 'box', 'dimensions' => [0.38, 0.16, 0.26], 'position' => [-1.02, 0.22, 0.48], 'rotation' => [0, 0, 0], 'material' => ['color' => '#262B33', 'metalness' => 0.45, 'roughness' => 0.4]],
                        // ATmega328P DIP-28 Microcontroller
                        ['id' => 'atmega328p', 'name' => 'ATmega328P Microcontroller', 'shape' => 'box', 'dimensions' => [1.75, 0.22, 0.46], 'position' => [0.42, 0.25, 0.42], 'rotation' => [0, 0, 0], 'material' => ['color' => '#181B20', 'metalness' => 0.22, 'roughness' => 0.48]],
                        ['id' => 'mcu_pins_top', 'name' => 'DIP IC Pin Array Top', 'shape' => 'pin_row', 'dimensions' => ['count' => 14, 'spacing' => 0.115, 'radius' => 0.018, 'height' => 0.14], 'position' => [0.42, 0.17, 0.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.2]],
                        ['id' => 'mcu_pins_bot', 'name' => 'DIP IC Pin Array Bottom', 'shape' => 'pin_row', 'dimensions' => ['count' => 14, 'spacing' => 0.115, 'radius' => 0.018, 'height' => 0.14], 'position' => [0.42, 0.17, 0.68], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.2]],
                        // 16MHz Crystal Oscillator
                        ['id' => 'crystal_16mhz', 'name' => '16 MHz Quartz Crystal', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.09, 'radiusBottom' => 0.09, 'height' => 0.28], 'position' => [-0.46, 0.22, -0.04], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#CFD8E3', 'metalness' => 0.92, 'roughness' => 0.18]],
                        // Reset Button
                        ['id' => 'reset_btn', 'name' => 'Reset Pushbutton', 'shape' => 'box', 'dimensions' => [0.24, 0.16, 0.18], 'position' => [-1.38, 0.22, -1.08], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E11D48', 'metalness' => 0.1, 'roughness' => 0.4]],
                        // Digital Header Strip (Top Rail D0-D13 + GND + AREF)
                        ['id' => 'digital_headers', 'name' => 'Digital Pins Rail (D0–D13)', 'shape' => 'box', 'dimensions' => [2.25, 0.34, 0.18], 'position' => [0.42, 0.31, -1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#14171A', 'metalness' => 0.1, 'roughness' => 0.6]],
                        // Power Header Strip (Bottom Left)
                        ['id' => 'power_headers', 'name' => 'Power Header Pins (3.3V, 5V, GND, Vin)', 'shape' => 'box', 'dimensions' => [0.95, 0.34, 0.18], 'position' => [-0.25, 0.31, 1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#14171A', 'metalness' => 0.1, 'roughness' => 0.6]],
                        // Analog Input Header Strip (Bottom Right A0-A5)
                        ['id' => 'analog_headers', 'name' => 'Analog Input Rail (A0–A5)', 'shape' => 'box', 'dimensions' => [0.78, 0.34, 0.18], 'position' => [0.88, 0.31, 1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#14171A', 'metalness' => 0.1, 'roughness' => 0.6]],
                        // Onboard Power LED (always soft green when running)
                        ['id' => 'onboard_pwr_led', 'name' => 'Onboard ON LED', 'shape' => 'box', 'dimensions' => [0.10, 0.06, 0.06], 'position' => [1.18, 0.17, -0.35], 'rotation' => [0, 0, 0], 'material' => ['color' => '#22C55E', 'emissive' => '#22C55E', 'emissiveIntensity' => 0.85]],
                        // Onboard Pin 13 LED (L)
                        ['id' => 'onboard_l_led', 'name' => 'Onboard LED (L - Pin 13)', 'shape' => 'box', 'dimensions' => [0.10, 0.06, 0.06], 'position' => [-0.55, 0.17, -0.78], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F59E0B', 'emissive' => '#F59E0B', 'emissiveIntensity' => 0.1]],
                        // Virtual Educational Circuit Breadboard Extension beside Pin 13
                        ['id' => 'mini_breadboard', 'name' => 'External Output Breadboard', 'shape' => 'box', 'dimensions' => [1.35, 0.16, 1.45], 'position' => [2.65, 0.08, -0.75], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F8FAFC', 'metalness' => 0.05, 'roughness' => 0.6]],
                        ['id' => 'wire_d13', 'name' => 'Pin D13 Output Wire', 'shape' => 'box', 'dimensions' => [1.72, 0.05, 0.05], 'position' => [1.45, 0.50, -1.16], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EF4444', 'metalness' => 0.15, 'roughness' => 0.45]],
                        ['id' => 'wire_gnd', 'name' => 'GND Return Wire', 'shape' => 'box', 'dimensions' => [1.88, 0.05, 0.05], 'position' => [1.45, 0.50, -0.46], 'rotation' => [0, 0, 0], 'material' => ['color' => '#111827', 'metalness' => 0.15, 'roughness' => 0.5]],
                        ['id' => 'resistor_220', 'name' => '220 Ω Current-Limiting Resistor', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.075, 'radiusBottom' => 0.075, 'height' => 0.45], 'position' => [2.52, 0.24, -1.16], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#D6B88D', 'metalness' => 0.1, 'roughness' => 0.5]],
                        ['id' => 'virtual_led', 'name' => 'Virtual Red LED (Pin 13 Load)', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.19], 'position' => [2.95, 0.42, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#DC2626', 'emissive' => '#EF4444', 'emissiveIntensity' => 0.1, 'transparent' => true, 'opacity' => 0.9]],
                        ['id' => 'virtual_led_base', 'name' => 'LED Base Rim', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.18, 'radiusBottom' => 0.21, 'height' => 0.18], 'position' => [2.95, 0.25, -0.82], 'rotation' => [0, 0, 0], 'material' => ['color' => '#991B1B', 'metalness' => 0.2, 'roughness' => 0.4]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_usb', 'node_id' => 'usb_port', 'label' => 'USB Port (Type-B)', 'role' => 'Programming & Power Interface', 'purpose' => 'Transfers compiled sketches from the computer via the ATmega16U2 USB-to-serial chip and supplies regulated 5V DC power.', 'position' => [-1.52, 0.72, -0.66]],
                        ['id' => 'hs_mcu', 'node_id' => 'atmega328p', 'label' => 'ATmega328P Microcontroller', 'role' => 'Central Processing Unit', 'purpose' => 'Runs stored setup() and loop() instructions at 16 MHz, controlling digital pins HIGH (5V) or LOW (0V).', 'position' => [0.42, 0.48, 0.42]],
                        ['id' => 'hs_pwr', 'node_id' => 'power_jack', 'label' => 'DC Barrel Jack & Power Rail', 'role' => 'External Power Input', 'purpose' => 'Accepts 7–12V external DC power and passes it through onboard voltage regulators to feed 5V and 3.3V rails.', 'position' => [-1.50, 0.72, 0.86]],
                        ['id' => 'hs_digital', 'node_id' => 'digital_headers', 'label' => 'Digital Pins (D0–D13)', 'role' => 'Digital Input / Output', 'purpose' => '14 configurable logic pins operating at 0V (LOW) or 5V (HIGH). Pin D13 drives our virtual LED circuit.', 'position' => [0.42, 0.56, -1.16]],
                        ['id' => 'hs_analog', 'node_id' => 'analog_headers', 'label' => 'Analog Inputs (A0–A5)', 'role' => 'Analog-to-Digital Conversion', 'purpose' => '6 ADC channels that sample continuous 0–5V sensor voltages into 10-bit integers (0–1023).', 'position' => [0.88, 0.56, 1.16]],
                        ['id' => 'hs_led', 'node_id' => 'virtual_led', 'label' => 'Virtual LED + 220 Ω Resistor', 'role' => 'Output Actuator Stage', 'purpose' => 'Lights up whenever Pin D13 outputs HIGH (5V). The 220 Ω resistor safely limits current (~13.6 mA).', 'position' => [2.95, 0.68, -0.82]],
                    ],
                    'simulation' => [
                        'mode' => 'circuit_blink',
                        'controls' => [
                            ['id' => 'blink_interval_ms', 'label' => 'Blink Interval (delay)', 'unit' => 'ms', 'min' => 150, 'max' => 2000, 'step' => 50, 'default' => 800],
                        ],
                        'led_nodes' => ['virtual_led', 'onboard_l_led'],
                        'signal_path' => [
                            [-1.4, 0.4, -0.66],
                            [-0.88, 0.25, -0.62],
                            [0.42, 0.36, 0.42],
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
                            ['title' => '1. Program Load (Input)', 'description' => 'Sketch arrives over USB (Type-B) into ATmega328P Flash memory.'],
                            ['title' => '2. Logic Execution (Program)', 'description' => 'ATmega328P executes digitalWrite(13, HIGH) in loop().'],
                            ['title' => '3. Current Output (Output)', 'description' => '5V flows out Pin D13, across the 220 Ω resistor (~13.6 mA), lighting the LED and returning to GND.'],
                            ['title' => '4. Low Cycle (Wait)', 'description' => 'After delay(interval), Pin D13 switches to LOW (0V) and LED turns OFF.'],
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
                'object_category' => 'optics_ranging',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote,
                'summary_explanation' => 'A LiDAR (Light Detection and Ranging) sensor measures distance by firing rapid near-infrared laser pulses toward an obstacle and measuring the exact nanosecond round-trip time-of-flight of the reflected light.',
                'working_principle' => 'An emitter diode projects a collimated laser pulse. When the pulse strikes a target at distance d, a fraction of photons reflects back into the optical receiver lens and photodiode. Using the speed of light c ≈ 299,792,458 m/s, the processor calculates d = (c × t) ÷ 2.',
                'learning_objectives' => [
                    'Identify the laser emitter aperture, optical receiver lens, drive housing, and reflection target.',
                    'Apply the Time-of-Flight distance equation: distance = (speed of light × round-trip time) ÷ 2.',
                    'Distinguish illustrative visualization speed from physical speed of light and sensor detection limits.',
                ],
                'example_application' => 'Autonomous Robot Obstacle Ranging: Move the obstacle back and forth and observe how round-trip nanosecond flight time scales linearly with distance.',
                'scene_spec' => [
                    'version' => '1.0',
                    'metadata' => [
                        'object_name' => 'LiDAR Time-of-Flight Sensor',
                        'category' => 'optics_ranging',
                        'simulation_disclaimer' => 'Illustrative Simulation: light pulses travel at 299,792,458 m/s in reality; optical travel is slowed millions of times on screen so you can watch emission, reflection, and reception.',
                        'camera' => ['position' => [2.2, 2.8, 5.2], 'target' => [1.1, 0.45, 0.0]],
                    ],
                    'geometry_nodes' => [
                        ['id' => 'lidar_base', 'name' => 'Mounting Base Plate', 'shape' => 'box', 'dimensions' => [1.45, 0.22, 1.45], 'position' => [-2.2, 0.11, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.45, 'roughness' => 0.42]],
                        ['id' => 'lidar_body', 'name' => 'Rotating Optical Turret', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.62, 'radiusBottom' => 0.65, 'height' => 0.56], 'position' => [-2.2, 0.50, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#0F172A', 'metalness' => 0.35, 'roughness' => 0.35]],
                        ['id' => 'lidar_ring', 'name' => 'Copper / Optical Trim Ring', 'shape' => 'torus', 'dimensions' => ['radius' => 0.63, 'tube' => 0.04], 'position' => [-2.2, 0.78, 0], 'rotation' => [1.5708, 0, 0], 'material' => ['color' => '#F97316', 'metalness' => 0.6, 'roughness' => 0.28]],
                        ['id' => 'emitter_lens', 'name' => 'Laser Emitter Lens', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.13, 'radiusBottom' => 0.13, 'height' => 0.12], 'position' => [-1.58, 0.56, -0.18], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#10B981', 'emissive' => '#10B981', 'emissiveIntensity' => 0.6, 'metalness' => 0.2, 'roughness' => 0.15]],
                        ['id' => 'receiver_lens', 'name' => 'Photodiode Receiver Lens', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.16, 'radiusBottom' => 0.16, 'height' => 0.12], 'position' => [-1.58, 0.56, 0.20], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#0EA5E9', 'emissive' => '#0EA5E9', 'emissiveIntensity' => 0.35, 'metalness' => 0.2, 'roughness' => 0.15]],
                        ['id' => 'uart_connector', 'name' => 'UART / Power Cable Port', 'shape' => 'box', 'dimensions' => [0.35, 0.18, 0.42], 'position' => [-2.95, 0.18, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.4, 'roughness' => 0.4]],
                        // Optical test bench rail
                        ['id' => 'bench_rail', 'name' => 'Ranging Bench Track', 'shape' => 'box', 'dimensions' => [6.6, 0.08, 1.6], 'position' => [0.8, 0.04, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.25, 'roughness' => 0.7]],
                        // Movable Obstacle
                        ['id' => 'target_obstacle', 'name' => 'Movable Target Obstacle', 'shape' => 'box', 'dimensions' => [0.22, 1.35, 1.15], 'position' => [1.5, 0.72, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#EAB308', 'metalness' => 0.15, 'roughness' => 0.45]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_emit', 'node_id' => 'emitter_lens', 'label' => 'Laser Emitter Aperture', 'role' => 'Light Pulse Source', 'purpose' => 'Fires short, focused near-infrared light pulses toward targets along the beam axis.', 'position' => [-1.54, 0.78, -0.18]],
                        ['id' => 'hs_recv', 'node_id' => 'receiver_lens', 'label' => 'Photodiode Receiver Lens', 'role' => 'Return Echo Capture', 'purpose' => 'Collects reflected photons from surfaces and triggers the high-speed Time-of-Flight timer stop signal.', 'position' => [-1.54, 0.78, 0.20]],
                        ['id' => 'hs_turret', 'node_id' => 'lidar_body', 'label' => 'Optical Housing & Timing Core', 'role' => 'Signal Processing', 'purpose' => 'Houses the brushless scan assembly and picosecond/nanosecond timer calculating d = (c × t) ÷ 2.', 'position' => [-2.2, 0.92, 0]],
                        ['id' => 'hs_target', 'node_id' => 'target_obstacle', 'label' => 'Reflective Obstacle (Draggable)', 'role' => 'Measured Target', 'purpose' => 'Scatters incoming laser light back toward the sensor. Drag left/right or use the distance slider.', 'position' => [1.5, 1.48, 0]],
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
                            ['title' => '1. Light Pulse Emission', 'description' => 'Laser diode emits a narrow optical pulse and starts the Time-of-Flight clock (t = 0).'],
                            ['title' => '2. Target Reflection', 'description' => 'The light pulse strikes the obstacle at distance d and scatters photons back.'],
                            ['title' => '3. Photodiode Reception', 'description' => 'Receiver captures the returning photons and records total round-trip time t.'],
                            ['title' => '4. Divide-by-2 Calculation', 'description' => 'Because light covered distance 2d (there and back), distance = (c × t) ÷ 2.'],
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
                'object_category' => 'wave_ranging',
                'reconstruction_mode' => 'verified_procedural_blueprint',
                'is_approximation' => true,
                'approximation_note' => $singleViewNote . ' Rear comparator/driver ICs are modeled from the standard HC-SR04 datasheet.',
                'summary_explanation' => 'The HC-SR04 ultrasonic sensor determines contactless distance (2 cm – 400 cm) by emitting high-frequency 40 kHz acoustic bursts from its Transmitter (T) and timing the reflected echo returning to its Receiver (R).',
                'working_principle' => 'When TRIG receives a 10 µs pulse, Transmitter (T) emits an 8-cycle 40 kHz ultrasound burst through air (~343 m/s at 20°C). The wave strikes a target object, reflects back, and triggers Receiver (R). The sensor sets ECHO HIGH for the exact round-trip time t, so one-way distance = (343 m/s × t) ÷ 2.',
                'learning_objectives' => [
                    'Identify the HC-SR04 Transmitter (T), Receiver (R), PCB timing crystal, and 4-pin interface (VCC, TRIG, ECHO, GND).',
                    'Explain why the acoustic round-trip time must be divided by 2: d = (speed of sound × echo time) ÷ 2.',
                    'Verify numeric echo calculations (e.g., 50 cm target → ~2.92 ms round-trip at 343 m/s) and identify out-of-range conditions.',
                ],
                'example_application' => 'Smart Parking / Water Level Sonar: Drag the target plate across 2 cm – 400 cm (and past 400 cm) to observe real-time echo waveforms, 2.92 ms timing at 50 cm, and missing-echo handling.',
                'scene_spec' => [
                    'version' => '1.0',
                    'metadata' => [
                        'object_name' => 'Ultrasonic Distance Sensor (HC-SR04)',
                        'category' => 'wave_ranging',
                        'simulation_disclaimer' => 'Educational Simulation: the 40 kHz sound burst is slowed visibly so you can observe the outgoing pulse and returning echo. Numeric calculations use 343 m/s at ~20°C (50 cm → 2.92 ms).',
                        'camera' => ['position' => [1.8, 2.6, 5.2], 'target' => [0.6, 0.55, 0.0]],
                    ],
                    'geometry_nodes' => [
                        // Sensor Stand
                        ['id' => 'sensor_stand', 'name' => 'Lab Mounting Bracket', 'shape' => 'box', 'dimensions' => [0.42, 0.95, 1.3], 'position' => [-2.42, 0.48, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.4, 'roughness' => 0.5]],
                        // Blue HC-SR04 PCB (oriented facing +X toward the target)
                        ['id' => 'hcsr04_pcb', 'name' => 'HC-SR04 Blue PCB', 'shape' => 'box', 'dimensions' => [0.12, 0.98, 2.15], 'position' => [-2.18, 0.85, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#0E5CAD', 'metalness' => 0.18, 'roughness' => 0.38]],
                        // Transmitter Cylinder (T)
                        ['id' => 'tx_transducer', 'name' => 'Ultrasonic Transmitter (T)', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.36, 'radiusBottom' => 0.36, 'height' => 0.54], 'position' => [-1.85, 0.85, -0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.85, 'roughness' => 0.25]],
                        ['id' => 'tx_mesh', 'name' => 'Transmitter Acoustic Grille', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.30, 'radiusBottom' => 0.30, 'height' => 0.04], 'position' => [-1.57, 0.85, -0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#1E293B', 'metalness' => 0.45, 'roughness' => 0.65]],
                        // Receiver Cylinder (R)
                        ['id' => 'rx_transducer', 'name' => 'Ultrasonic Receiver (R)', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.36, 'radiusBottom' => 0.36, 'height' => 0.54], 'position' => [-1.85, 0.85, 0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#CBD5E1', 'metalness' => 0.85, 'roughness' => 0.25]],
                        ['id' => 'rx_mesh', 'name' => 'Receiver Acoustic Grille', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.30, 'radiusBottom' => 0.30, 'height' => 0.04], 'position' => [-1.57, 0.85, 0.56], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#1E293B', 'metalness' => 0.45, 'roughness' => 0.65]],
                        // 4.000 MHz Quartz Crystal Top Center
                        ['id' => 'hc_crystal', 'name' => '4.000 MHz Crystal Oscillator', 'shape' => 'box', 'dimensions' => [0.16, 0.22, 0.46], 'position' => [-2.04, 1.24, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.18]],
                        // 4 Header Pins (VCC, TRIG, ECHO, GND)
                        ['id' => 'hc_pins', 'name' => 'VCC / TRIG / ECHO / GND Pins', 'shape' => 'pin_row', 'dimensions' => ['count' => 4, 'spacing' => 0.16, 'radius' => 0.025, 'height' => 0.36], 'position' => [-2.18, 0.25, 0], 'rotation' => [0, 1.5708, 0], 'material' => ['color' => '#FACC15', 'metalness' => 0.85, 'roughness' => 0.25]],
                        // Optical / Acoustic Track Base
                        ['id' => 'bench_rail', 'name' => 'Distance Calibration Track', 'shape' => 'box', 'dimensions' => [6.8, 0.08, 1.9], 'position' => [0.75, 0.04, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.2, 'roughness' => 0.72]],
                        // Movable Reflective Target
                        ['id' => 'target_obstacle', 'name' => 'Movable Target Plate', 'shape' => 'box', 'dimensions' => [0.18, 1.45, 1.35], 'position' => [-0.45, 0.78, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#F59E0B', 'metalness' => 0.18, 'roughness' => 0.42]],
                    ],
                    'hotspots' => [
                        ['id' => 'hs_tx', 'node_id' => 'tx_transducer', 'label' => 'Transmitter (T) — 40 kHz', 'role' => 'Acoustic Pulse Emitter', 'purpose' => 'Piezo transducer that vibrates at 40 kHz to transmit ultrasonic sound bursts through air.', 'position' => [-1.85, 1.30, -0.56]],
                        ['id' => 'hs_rx', 'node_id' => 'rx_transducer', 'label' => 'Receiver (R) — Echo Detector', 'role' => 'Echo Sensor', 'purpose' => 'Captures reflected ultrasonic waves returning from the target and stops the ECHO timing pulse.', 'position' => [-1.85, 1.30, 0.56]],
                        ['id' => 'hs_pcb', 'node_id' => 'hcsr04_pcb', 'label' => 'PCB & 4 MHz Crystal', 'role' => 'Timing & Control Circuitry', 'purpose' => 'Generates the 40 kHz carrier and drives control logic comparing transmitted and received echoes.', 'position' => [-2.04, 1.48, 0]],
                        ['id' => 'hs_pins', 'node_id' => 'hc_pins', 'label' => '4-Pin Header (VCC, TRIG, ECHO, GND)', 'role' => 'Microcontroller Interface', 'purpose' => 'VCC powers at 5V, TRIG receives a 10 µs trigger pulse, ECHO stays HIGH for round-trip flight time, GND grounds.', 'position' => [-2.18, 0.15, 0.48]],
                        ['id' => 'hs_target', 'node_id' => 'target_obstacle', 'label' => 'Movable Target Surface', 'role' => 'Acoustic Reflector', 'purpose' => 'Reflects ultrasonic sound waves back toward Receiver (R). Drag horizontally or adjust slider to test range.', 'position' => [-0.45, 1.56, 0]],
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
                            ['title' => '2. Surface Reflection', 'description' => 'Acoustic wavefront hits the target at distance d and reflects back into air.'],
                            ['title' => '3. Echo Reception', 'description' => 'Receiver (R) detects the returning echo and closes the ECHO pulse timer.'],
                            ['title' => '4. Divide Round-Trip by 2', 'description' => 'Since sound traveled d out + d back (2d total), d = (343 m/s × round-trip time) ÷ 2. At 50 cm, t ≈ 2.92 ms.'],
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
                    'reconstruction_mode' => 'verified_procedural_blueprint',
                    'summary' => 'A brushed DC electric motor converts direct-current electrical energy into continuous rotational mechanical torque using Lorentz forces between a magnetic stator field and a current-carrying rotor armature.',
                    'working' => 'Current flows through carbon brushes and a split-ring commutator into armature copper windings inside a permanent magnet field. Every half-turn, the commutator reverses coil current so torque always acts in the same rotational direction (F = B × I × L).',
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
                    'reconstruction_mode' => 'verified_procedural_blueprint',
                    'summary' => 'A compound microscope uses two converging glass lens systems — the objective lens and eyepiece (ocular) — to produce a greatly magnified virtual image of microscopic specimens.',
                    'working' => 'Light from the illuminator passes through the specimen slide on the stage. The objective lens forms an enlarged real inverted image inside the body tube, which the eyepiece magnifies further (M_total = M_objective × M_eyepiece).',
                ]
            );
        }

        return null;
    }

    /**
     * Runtime General-Purpose Semantic Scene & Simulation Synthesizer.
     * Handles ANY unseen educational object automatically without developer hardcoding.
     */
    public static function synthesizeGeneralLesson(string $objectName, array $context = []): array
    {
        $cleanName = trim($objectName) ?: 'Unidentified Educational Apparatus';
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

        if (preg_match('/(motor|turbine|generator|dynamo|gear|pulley|fan|windmill|rotor|centrifuge|pendulum|engine|flywheel|crank|lever)/i', $text)) {
            return 'mechanics_actuators';
        }
        if (preg_match('/(microscope|telescope|prism|lens|spectrometer|periscope|camera|projector|mirror|diffraction|refract)/i', $text)) {
            return 'optical_imaging';
        }
        if (preg_match('/(sonar|ultrasonic|radar|lidar|echolocat|doppler|wave|antenna|transceiver)/i', $text)) {
            return 'wave_ranging';
        }
        if (preg_match('/(circuit|resistor|capacitor|inductor|transformer|solenoid|breadboard|relay|transistor|diode|led|battery|solar|voltmeter|ammeter|oscilloscope|esp32|raspberry|sensor|board|chip|pcb|ic)/i', $text)) {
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

        // Fall back to visual color cue heuristics if name itself is very generic
        $palette = $context['visual_traits'] ?? [];
        if (!empty($palette['pcb_score']) && $palette['pcb_score'] > 0.28) {
            return 'electronics';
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
            'mechanics_actuators' => 'Mechanics & Electromagnetism',
            'fluid_thermal' => 'Fluid Mechanics & Thermodynamics',
            'biology_anatomy' => 'Biology & Life Sciences',
            'earth_science' => 'Earth & Environmental Science',
            'chemistry_lab' => 'Chemistry & Laboratory Science',
            'general_conceptual' => 'Applied Science & Engineering',
        ];
        return $map[$category] ?? 'STEM Education';
    }

    /**
     * Synthesize a complete multi-part 3D scene graph + functional simulation
     * for any domain (works for arbitrary unseen educational objects at runtime).
     */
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
            ? 'Identification requires teacher confirmation. 3D scene uses an editable domain approximation with calibrated photo reference geometry; occluded rear/side geometry is inferred.'
            : 'Single-view/synthesized educational 3D reconstruction: non-visible rear/internal structures are inferred from domain geometry rather than laser-scanned.';

        // Build domain-authentic 3D geometry & interactive functional simulation
        switch ($category) {
            case 'mechanics_actuators':
                $nodes = [
                    ['id' => 'base_plinth', 'name' => 'Apparatus Frame Base', 'shape' => 'box', 'dimensions' => [3.2, 0.22, 1.8], 'position' => [0, 0.11, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#334155', 'metalness' => 0.4, 'roughness' => 0.5]],
                    ['id' => 'stator_shell', 'name' => 'Stator / Field Housing', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.85, 'radiusBottom' => 0.85, 'height' => 1.65], 'position' => [-0.35, 1.05, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => $primaryHex, 'metalness' => 0.5, 'roughness' => 0.35, 'transparent' => true, 'opacity' => 0.65]],
                    ['id' => 'field_coil_top', 'name' => 'Primary Field / Stator Element', 'shape' => 'box', 'dimensions' => [1.3, 0.28, 0.72], 'position' => [-0.35, 1.72, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#B45309', 'metalness' => 0.65, 'roughness' => 0.32]],
                    ['id' => 'rotor_shaft', 'name' => 'Rotating Drive Shaft', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.10, 'radiusBottom' => 0.10, 'height' => 2.95], 'position' => [0.20, 1.05, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.9, 'roughness' => 0.18]],
                    ['id' => 'rotor_core', 'name' => 'Rotating Armature / Rotor Assembly', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.48, 'radiusBottom' => 0.48, 'height' => 1.05], 'position' => [-0.35, 1.05, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#F59E0B', 'metalness' => 0.72, 'roughness' => 0.28]],
                    ['id' => 'rotor_fin_1', 'name' => 'Blade / Coil Segment A', 'shape' => 'box', 'dimensions' => [0.12, 0.92, 0.28], 'position' => [1.35, 1.05, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $accentHex, 'metalness' => 0.4, 'roughness' => 0.3]],
                    ['id' => 'rotor_fin_2', 'name' => 'Blade / Coil Segment B', 'shape' => 'box', 'dimensions' => [0.12, 0.28, 0.92], 'position' => [1.35, 1.05, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $accentHex, 'metalness' => 0.4, 'roughness' => 0.3]],
                    ['id' => 'terminal_block', 'name' => 'Input Power Terminals', 'shape' => 'box', 'dimensions' => [0.5, 0.32, 0.42], 'position' => [-1.25, 0.38, 0.55], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.2, 'roughness' => 0.6]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Reference View', 'shape' => 'photo_panel', 'dimensions' => [1.2, 0.9, 0.04], 'position' => [-1.25, 0.85, -0.78], 'rotation' => [0, 0.35, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_input', 'node_id' => 'terminal_block', 'label' => 'Input Energy Feed', 'role' => 'Supply Stage', 'purpose' => 'Supplies driving energy (DC electrical voltage or fluid torque) into the system.', 'position' => [-1.25, 0.68, 0.55]],
                    ['id' => 'hs_stator', 'node_id' => 'stator_shell', 'label' => 'Stator / Stationary Field', 'role' => 'Reference Frame & Field', 'purpose' => 'Creates a stationary magnetic or mechanical reaction frame enclosing the active rotor.', 'position' => [-0.35, 1.98, 0]],
                    ['id' => 'hs_rotor', 'node_id' => 'rotor_core', 'label' => 'Active Rotor / Armature', 'role' => 'Energy Conversion Core', 'purpose' => 'Converts input power into continuous angular momentum (τ = r × F).', 'position' => [-0.35, 1.38, 0.52]],
                    ['id' => 'hs_shaft', 'node_id' => 'rotor_fin_1', 'label' => 'Output Shaft & Load', 'role' => 'Mechanical Output', 'purpose' => 'Delivers usable rotational speed (RPM) and mechanical power (P = τ × ω).', 'position' => [1.35, 1.62, 0]],
                ];
                $simulation = [
                    'mode' => 'rotary_mechanical',
                    'rotating_nodes' => ['rotor_core', 'rotor_shaft', 'rotor_fin_1', 'rotor_fin_2'],
                    'rotation_axis' => 'x',
                    'flow_path' => [[-1.25, 0.45, 0.55], [-0.95, 1.05, 0.45], [-0.35, 1.35, 0.0], [0.45, 1.05, 0.0], [1.35, 1.05, 0.0]],
                    'controls' => [
                        ['id' => 'drive_input', 'label' => 'Input Drive Voltage / Flow', 'unit' => 'V', 'min' => 0, 'max' => 24, 'step' => 1, 'default' => 12],
                        ['id' => 'mechanical_load', 'label' => 'Mechanical Load Factor', 'unit' => 'x', 'min' => 1, 'max' => 5, 'step' => 0.5, 'default' => 1.5],
                    ],
                    'steps' => [
                        ['title' => '1. Energy Input', 'description' => "Input excitation enters {$objectName} via its supply interface."],
                        ['title' => '2. Torque Generation', 'description' => 'Interaction inside the active stator/rotor zone produces rotational force.'],
                        ['title' => '3. Sustained Shaft Rotation', 'description' => 'Continuous angular acceleration balances against the applied load factor.'],
                        ['title' => '4. Mechanical Power Output', 'description' => 'Output shaft delivers measurable RPM and power (P = τ × ω).'],
                    ],
                ];
                $summary = $overrides['summary'] ?? ($wikiSummary ?: "{$objectName} is an electromechanical/rotary apparatus that converts input energy into controlled rotational motion and mechanical torque.");
                $working = $overrides['working'] ?? "Input energy feeds into the stationary field and rotating core assembly of {$objectName}, generating tangential force that rotates the output shaft against mechanical load. Adjusting input drive or load dynamically changes RPM and power output.";
                break;

            case 'optical_imaging':
                $nodes = [
                    ['id' => 'optical_base', 'name' => 'Optical Bench & Stand', 'shape' => 'box', 'dimensions' => [4.4, 0.20, 1.5], 'position' => [0, 0.10, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.35, 'roughness' => 0.55]],
                    ['id' => 'light_source', 'name' => 'Illuminator / Object Source', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.28, 'radiusBottom' => 0.32, 'height' => 0.42], 'position' => [-1.65, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#FDE047', 'emissive' => '#FACC15', 'emissiveIntensity' => 0.65]],
                    ['id' => 'specimen_stage', 'name' => 'Stage / Specimen Plane', 'shape' => 'box', 'dimensions' => [0.12, 1.05, 0.95], 'position' => [-0.85, 0.85, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#475569', 'metalness' => 0.4, 'roughness' => 0.4]],
                    ['id' => 'objective_lens', 'name' => 'Primary Objective Lens / Optic', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.42, 'radiusBottom' => 0.42, 'height' => 0.18], 'position' => [0.05, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#38BDF8', 'metalness' => 0.1, 'roughness' => 0.08, 'transparent' => true, 'opacity' => 0.7]],
                    ['id' => 'optic_tube', 'name' => 'Optical Barrel / Housing', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.46, 'radiusBottom' => 0.46, 'height' => 2.15], 'position' => [0.55, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#0F172A', 'metalness' => 0.45, 'roughness' => 0.35, 'transparent' => true, 'opacity' => 0.42]],
                    ['id' => 'eyepiece_lens', 'name' => 'Eyepiece / Focal Plane', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.32, 'radiusBottom' => 0.32, 'height' => 0.16], 'position' => [1.55, 0.85, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#0284C7', 'metalness' => 0.15, 'roughness' => 0.1, 'transparent' => true, 'opacity' => 0.78]],
                    ['id' => 'image_plane', 'name' => 'Observer / Image Screen', 'shape' => 'box', 'dimensions' => [0.08, 1.1, 1.1], 'position' => [2.05, 0.85, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#E2E8F0', 'metalness' => 0.1, 'roughness' => 0.5]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Reference View', 'shape' => 'photo_panel', 'dimensions' => [1.1, 0.85, 0.04], 'position' => [-1.6, 0.72, -0.78], 'rotation' => [0, 0.25, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_src', 'node_id' => 'light_source', 'label' => 'Light / Ray Source', 'role' => 'Illumination Input', 'purpose' => 'Projects parallel/diverging rays through the specimen or input aperture.', 'position' => [-1.65, 1.25, 0]],
                    ['id' => 'hs_stage', 'node_id' => 'specimen_stage', 'label' => 'Specimen / Target Stage', 'role' => 'Object Plane', 'purpose' => 'Positions the sample precisely at the focal zone of the primary lens.', 'position' => [-0.85, 1.48, 0]],
                    ['id' => 'hs_obj', 'node_id' => 'objective_lens', 'label' => 'Objective Lens Element', 'role' => 'Primary Refraction / Magnification', 'purpose' => 'Bends incoming rays according to Snell’s law to form an enlarged intermediate image.', 'position' => [0.05, 1.38, 0]],
                    ['id' => 'hs_eye', 'node_id' => 'eyepiece_lens', 'label' => 'Eyepiece / Viewing Optic', 'role' => 'Secondary Magnification', 'purpose' => 'Magnifies the intermediate image toward the observer or detector (M_total = M_obj × M_eye).', 'position' => [1.55, 1.28, 0]],
                ];
                $simulation = [
                    'mode' => 'optical_rays',
                    'lens_node' => 'objective_lens',
                    'flow_path' => [[-1.55, 0.85, 0], [-0.85, 1.05, 0], [0.05, 1.08, 0], [0.85, 0.85, 0], [1.55, 0.70, 0], [2.02, 0.70, 0]],
                    'controls' => [
                        ['id' => 'magnification', 'label' => 'Objective Magnification', 'unit' => 'x', 'min' => 4, 'max' => 100, 'step' => 2, 'default' => 40],
                    ],
                    'steps' => [
                        ['title' => '1. Illumination', 'description' => 'Photons leave the light source and pass through the specimen on the stage.'],
                        ['title' => '2. Objective Refraction', 'description' => 'Primary curved lens refracts rays through its focal point to magnify the real image.'],
                        ['title' => '3. Eyepiece Projection', 'description' => 'Secondary eyepiece lens collimates magnified rays onto the viewer image plane.'],
                    ],
                ];
                $summary = $overrides['summary'] ?? ($wikiSummary ?: "{$objectName} channels and refracts light rays across precision optical elements to magnify or disperse spectral details.");
                $working = $overrides['working'] ?? "Rays from the illumination source pass through the object plane and undergo refraction across curved glass lenses toward the focal plane, achieving total magnification M = M_objective × M_eyepiece.";
                break;

            case 'electronics':
                $nodes = [
                    ['id' => 'pcb', 'name' => 'Main Circuit Substrate', 'shape' => 'box', 'dimensions' => [3.2, 0.14, 2.1], 'position' => [0, 0.07, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $primaryHex ?: '#0F766E', 'metalness' => 0.18, 'roughness' => 0.42]],
                    ['id' => 'input_port', 'name' => 'Input Power / Signal Terminal', 'shape' => 'box', 'dimensions' => [0.55, 0.36, 0.55], 'position' => [-1.32, 0.32, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#94A3B8', 'metalness' => 0.8, 'roughness' => 0.25]],
                    ['id' => 'control_ic', 'name' => 'Active Control / Processing Module', 'shape' => 'box', 'dimensions' => [1.1, 0.22, 0.78], 'position' => [0, 0.25, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#18181B', 'metalness' => 0.25, 'roughness' => 0.45]],
                    ['id' => 'passive_comp', 'name' => 'Regulation / Passive Network', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.18, 'radiusBottom' => 0.18, 'height' => 0.48], 'position' => [-0.62, 0.38, -0.58], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1D4ED8', 'metalness' => 0.35, 'roughness' => 0.35]],
                    ['id' => 'output_load', 'name' => 'Output Indicator / Load Stage', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.24], 'position' => [1.28, 0.38, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#22C55E', 'emissive' => '#22C55E', 'emissiveIntensity' => 0.15, 'transparent' => true, 'opacity' => 0.9]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Reference Photo', 'shape' => 'photo_panel', 'dimensions' => [1.4, 1.0, 0.04], 'position' => [0, 0.95, -1.12], 'rotation' => [0, 0, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_in', 'node_id' => 'input_port', 'label' => 'Input Terminal / Supply', 'role' => 'Electrical Input', 'purpose' => 'Accepts supply voltage and input signals into the circuit.', 'position' => [-1.32, 0.68, 0]],
                    ['id' => 'hs_ic', 'node_id' => 'control_ic', 'label' => 'Core Semiconductor / Stage', 'role' => 'Signal Processing', 'purpose' => 'Modulates, regulates, or switches electrical current according to circuit design.', 'position' => [0, 0.56, 0]],
                    ['id' => 'hs_pass', 'node_id' => 'passive_comp', 'label' => 'Regulation & Filtering Stage', 'role' => 'Stabilization', 'purpose' => 'Smooths voltage transients and limits current safely.', 'position' => [-0.62, 0.75, -0.58]],
                    ['id' => 'hs_out', 'node_id' => 'output_load', 'label' => 'Output Load / Indicator', 'role' => 'Circuit Output', 'purpose' => 'Demonstrates active power delivery obeying Ohm’s Law (I = V / R).', 'position' => [1.28, 0.74, 0]],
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
                        ['title' => '1. Voltage Excitation', 'description' => "Supply voltage enters {$objectName}'s input stage."],
                        ['title' => '2. Regulation & Control', 'description' => 'Active and passive components regulate signal conditioning and current limiting.'],
                        ['title' => '3. Output Activation', 'description' => 'Current drives the output load in proportion to I = V ÷ R and Power P = V × I.'],
                    ],
                ];
                $summary = $wikiSummary ?: "{$objectName} is an electronic/electrical component that processes voltage and current along controlled conductive pathways to drive an output function.";
                $working = "Applying input voltage across {$objectName} drives charge carriers through its active core and passive regulation network, producing controlled output current (I = V / R) and power dissipation (P = V × I).";
                break;

            case 'fluid_thermal':
            case 'biology_anatomy':
            case 'earth_science':
            case 'chemistry_lab':
                $flowColor = $category === 'biology_anatomy' ? '#EF4444' : ($category === 'earth_science' ? '#F97316' : '#38BDF8');
                $chamberColor = $category === 'biology_anatomy' ? '#DC2626' : ($category === 'earth_science' ? '#78350F' : '#0284C7');
                $nodes = [
                    ['id' => 'outer_vessel', 'name' => 'Outer Structure / Chamber', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 1.05, 'radiusBottom' => 1.25, 'height' => 1.75], 'position' => [0, 0.90, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $primaryHex, 'metalness' => 0.12, 'roughness' => 0.35, 'transparent' => true, 'opacity' => 0.42]],
                    ['id' => 'active_core', 'name' => 'Active Internal Chamber / Core', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.56], 'position' => [0, 0.72, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $chamberColor, 'emissive' => $flowColor, 'emissiveIntensity' => 0.25]],
                    ['id' => 'conduit_in', 'name' => 'Intake / Input Pathway', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.18, 'radiusBottom' => 0.18, 'height' => 1.2], 'position' => [-1.25, 0.65, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#64748B', 'metalness' => 0.3, 'roughness' => 0.4]],
                    ['id' => 'conduit_out', 'name' => 'Outlet / Release Pathway', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.20, 'radiusBottom' => 0.20, 'height' => 1.15], 'position' => [0, 1.82, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $flowColor, 'metalness' => 0.15, 'roughness' => 0.3, 'transparent' => true, 'opacity' => 0.75]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Reference Photo', 'shape' => 'photo_panel', 'dimensions' => [1.4, 1.05, 0.04], 'position' => [1.55, 0.95, 0], 'rotation' => [0, -0.45, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_in', 'node_id' => 'conduit_in', 'label' => 'Input / Intake Channel', 'role' => 'Supply Pathway', 'purpose' => 'Introduces fluid, nutrients, pressure, or reactants into the central chamber.', 'position' => [-1.25, 0.95, 0]],
                    ['id' => 'hs_core', 'node_id' => 'active_core', 'label' => 'Primary Functional Zone', 'role' => 'Transformation Stage', 'purpose' => 'Where pressure, thermal transfer, exchange, or biological/chemical processing takes place.', 'position' => [0, 0.85, 0.62]],
                    ['id' => 'hs_out', 'node_id' => 'conduit_out', 'label' => 'Output / Discharge Channel', 'role' => 'Exit Stage', 'purpose' => 'Carries processed output, circulation, vapor, or force out of the structure.', 'position' => [0, 2.42, 0]],
                ];
                $simulation = [
                    'mode' => 'process_flow',
                    'pulse_node' => 'active_core',
                    'particle_color' => $flowColor,
                    'flow_path' => [[-1.75, 0.65, 0], [-0.85, 0.65, 0], [0, 0.72, 0], [0, 1.55, 0], [0, 2.38, 0]],
                    'controls' => [
                        ['id' => 'process_intensity', 'label' => 'Process Rate / Driving Pressure', 'unit' => '%', 'min' => 20, 'max' => 200, 'step' => 10, 'default' => 100],
                    ],
                    'steps' => [
                        ['title' => '1. Intake Phase', 'description' => "Input stream enters {$objectName} along the primary intake conduit."],
                        ['title' => '2. Internal Reaction / Transfer', 'description' => 'Active core expands/processes material proportional to the driving rate slider.'],
                        ['title' => '3. Output Delivery', 'description' => 'Processed stream exits via the outlet pathway in a continuous cycle.'],
                    ],
                ];
                $summary = $wikiSummary ?: "{$objectName} is a scientific/natural system modeled as a 3D multi-chamber process showing intake, internal transformation, and output flow.";
                $working = "Material or energy enters through the intake pathway into the active core, undergoes transformation or pressurization proportional to the driving rate, and flows outward through the discharge pathway.";
                break;

            default:
                // General conceptual / unseen educational object with interactive 3D breakdown + photo proxy
                $nodes = [
                    ['id' => 'pedestal_base', 'name' => 'Analytical Base Platform', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 1.55, 'radiusBottom' => 1.70, 'height' => 0.18], 'position' => [0, 0.09, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#1E293B', 'metalness' => 0.3, 'roughness' => 0.6]],
                    ['id' => 'primary_body', 'name' => "{$objectName} Primary Assembly", 'shape' => 'box', 'dimensions' => [1.95, 1.35, 0.55], 'position' => [0, 0.92, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => $primaryHex, 'metalness' => 0.25, 'roughness' => 0.45]],
                    ['id' => 'input_module', 'name' => 'Input / Excitation Interface', 'shape' => 'cylinder', 'dimensions' => ['radiusTop' => 0.22, 'radiusBottom' => 0.22, 'height' => 0.58], 'position' => [-1.18, 0.92, 0], 'rotation' => [0, 0, 1.5708], 'material' => ['color' => '#38BDF8', 'metalness' => 0.45, 'roughness' => 0.3]],
                    ['id' => 'active_element', 'name' => 'Functional Mechanism Zone', 'shape' => 'sphere', 'dimensions' => ['radius' => 0.32], 'position' => [0, 0.92, 0.38], 'rotation' => [0, 0, 0], 'material' => ['color' => $accentHex, 'emissive' => $accentHex, 'emissiveIntensity' => 0.25]],
                    ['id' => 'output_module', 'name' => 'Output / Observable Stage', 'shape' => 'box', 'dimensions' => [0.42, 0.48, 0.42], 'position' => [1.18, 0.92, 0], 'rotation' => [0, 0, 0], 'material' => ['color' => '#10B981', 'metalness' => 0.3, 'roughness' => 0.35]],
                ];
                if ($photoAssetId) {
                    $nodes[] = ['id' => 'photo_reference', 'name' => 'Uploaded Source View', 'shape' => 'photo_panel', 'dimensions' => [1.85, 1.25, 0.04], 'position' => [0, 0.92, 0.30], 'rotation' => [0, 0, 0], 'asset_id' => $photoAssetId, 'material' => ['color' => '#FFFFFF']];
                }
                $hotspots = [
                    ['id' => 'hs_input', 'node_id' => 'input_module', 'label' => 'Input / Stimulus Stage', 'role' => 'Initial Energy or Signal Input', 'purpose' => 'Where energy, force, matter, or information enters the object.', 'position' => [-1.18, 1.32, 0]],
                    ['id' => 'hs_core', 'node_id' => 'active_element', 'label' => 'Core Functional Mechanism', 'role' => 'Active Conversion', 'purpose' => "Key active zone illustrating the operating principle of {$objectName}.", 'position' => [0, 1.40, 0.42]],
                    ['id' => 'hs_output', 'node_id' => 'output_module', 'label' => 'Observable Output Stage', 'role' => 'Result / Effect', 'purpose' => 'Shows the resulting physical, chemical, mechanical, or informational output.', 'position' => [1.18, 1.32, 0]],
                ];
                $simulation = [
                    'mode' => 'process_flow',
                    'pulse_node' => 'active_element',
                    'particle_color' => '#38BDF8',
                    'flow_path' => [[-1.35, 0.92, 0.25], [-0.45, 0.92, 0.35], [0, 0.92, 0.42], [0.55, 0.92, 0.35], [1.22, 0.92, 0.25]],
                    'controls' => [
                        ['id' => 'process_intensity', 'label' => 'Process / Demonstration Rate', 'unit' => '%', 'min' => 25, 'max' => 200, 'step' => 25, 'default' => 100],
                    ],
                    'steps' => [
                        ['title' => '1. Structure & Input', 'description' => "Identify the primary front structure of {$objectName} and locate where energy or material enters."],
                        ['title' => '2. Active Process Transfer', 'description' => 'Particles trace the internal functional transfer across the central mechanism.'],
                        ['title' => '3. Resulting Educational Output', 'description' => 'Observe how the output stage responds as process rate changes.'],
                    ],
                ];
                $summary = $wikiSummary ?: "{$objectName} — photo-guided educational 3D approximation generated for interactive inspection and working-principle demonstration.";
                $working = "Notice: {$objectName} is synthesized as an editable conceptual 3D model aligned to your uploaded view. Playing the simulation highlights the Input → Mechanism → Output transfer sequence; teachers can refine part labels and explanations before assigning.";
                break;
        }

        return [
            'title' => "{$objectName} — Interactive 3D Working Lab",
            'subject' => $subject,
            'object_name' => $objectName,
            'object_category' => $category,
            'reconstruction_mode' => $overrides['reconstruction_mode'] ?? 'general_domain_synthesizer',
            'is_approximation' => true,
            'approximation_note' => $approxNote,
            'summary_explanation' => $summary,
            'working_principle' => $working,
            'learning_objectives' => [
                "Inspect the spatial parts and functional roles of {$objectName} in 3D.",
                "Trace the working principle and active signal/energy transfer during simulation playback.",
                "Observe how changing input parameters affects the resulting physical or functional behavior.",
            ],
            'example_application' => "Interactive Concept Demo: Switch to Play Simulation mode, adjust the control slider, and follow the step-by-step animated sequence to understand {$objectName} in action.",
            'scene_spec' => [
                'version' => '1.0',
                'metadata' => [
                    'object_name' => $objectName,
                    'category' => $category,
                    'simulation_disclaimer' => 'Educational Approximation: geometry and visual timing are adapted for interactive conceptual understanding; occluded surfaces are inferred unless a multi-view mesh or .glb file is provided.',
                    'camera' => ['position' => [0.5, 2.4, 4.4], 'target' => [0, 0.85, 0]],
                ],
                'geometry_nodes' => $nodes,
                'hotspots' => $hotspots,
                'simulation' => $simulation,
            ],
        ];
    }
}
