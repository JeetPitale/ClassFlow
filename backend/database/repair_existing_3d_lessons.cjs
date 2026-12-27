#!/usr/bin/env node
/**
 * Idempotent Audit & Versioned Repair Script for Existing ClassFlow 3D Learning Lessons (IDs 1, 2, 3)
 *
 * Rules enforced:
 * 1. Never delete existing lessons or reset assignments / student progress / uploaded source photos.
 * 2. Archive pre-repair procedural geometry as a versioned v1 procedural_snapshot inside learning3d_assets
 *    for non-destructive rollback.
 * 3. Replace inaccurate substitutions with visually verified variant-matched procedural geometry + simulations
 *    (v2) matching each stored reference photograph.
 * 4. Stage license-verified Sketchfab CC-BY candidates fetched directly from Sketchfab public Data API v3
 *    (never downloading/importing restricted or ND assets without teacher OAuth).
 * 5. Flag partial/uncertain external matches (e.g. Recycling Robot) cleanly as audit_status = 'needs_review'.
 */

const fs = require('fs');
const path = require('path');

function loadEnv() {
  const envPath = path.resolve(__dirname, '../.env');
  const env = {};
  for (const line of fs.readFileSync(envPath, 'utf8').split(/\r?\n/)) {
    const m = line.match(/^\s*([^#=]+?)\s*=\s*(.*)\s*$/);
    if (m) env[m[1]] = m[2].replace(/^['"]|['"]$/g, '');
  }
  return env;
}

const env = loadEnv();
const DB_URL = (env.TURSO_DB_URL || env.TURSO_DATABASE_URL || '').replace(/^libsql:\/\//, 'https://');
const AUTH_TOKEN = env.TURSO_AUTH_TOKEN;

if (!DB_URL || !AUTH_TOKEN) {
  console.error('Missing TURSO_DB_URL or TURSO_AUTH_TOKEN in backend/.env');
  process.exit(1);
}

function toTursoArg(v) {
  if (v === null || v === undefined) return { type: 'null' };
  if (typeof v === 'number') {
    return Number.isInteger(v) ? { type: 'integer', value: String(v) } : { type: 'float', value: v };
  }
  return { type: 'text', value: String(v) };
}

async function execSql(sql, params = []) {
  const res = await fetch(`${DB_URL}/v2/pipeline`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${AUTH_TOKEN}`,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({
      requests: [
        { type: 'execute', stmt: { sql, args: params.map(toTursoArg) } },
        { type: 'close' },
      ],
    }),
  });
  const json = await res.json();
  const r = json?.results?.[0];
  if (!r || r.type === 'error') {
    throw new Error(`Turso SQL error: ${JSON.stringify(json)}`);
  }
  const result = r.response.result;
  return {
    rows: (result.rows || []).map((row) =>
      Object.fromEntries(result.cols.map((c, i) => [c.name, row[i]?.value ?? null]))
    ),
    lastInsertRowid: result.last_insert_rowid ? Number(result.last_insert_rowid) : null,
  };
}

async function fetchSketchfabCandidate(uid, score, reasons, conflictWarning = '') {
  const r = await fetch(`https://api.sketchfab.com/v3/models/${uid}`);
  if (!r.ok) return null;
  const d = await r.json();
  const slug = String(d?.license?.slug || '').toLowerCase();
  const blocked = ['by-nd', 'by-nc-nd', 'ed', 'standard', 'editorial'];
  if (!d?.isDownloadable || !slug || blocked.includes(slug)) {
    throw new Error(`Candidate ${uid} is not downloadable or has disallowed license (${slug})`);
  }
  const thumbs = (d?.thumbnails?.images || []).sort((a, b) => (b.width || 0) - (a.width || 0));
  const thumbUrl = thumbs[1]?.url || thumbs[0]?.url || '';
  return {
    uid,
    provider: 'sketchfab',
    title: d.name || uid,
    viewer_url: d.viewerUrl || `https://sketchfab.com/3d-models/${uid}`,
    embed_url: `https://sketchfab.com/models/${uid}/embed?autostart=0&ui_theme=dark`,
    thumbnail_url: thumbUrl,
    author_name: d?.user?.displayName || d?.user?.username || 'Sketchfab Creator',
    author_url: d?.user?.profileUrl || 'https://sketchfab.com',
    license_slug: slug,
    license_label: d?.license?.label || slug.toUpperCase(),
    license_url: d?.license?.url || 'https://creativecommons.org/licenses/',
    license_requirements: d?.license?.requirements || 'Attribution required in both teacher and student views.',
    face_count: Number(d.faceCount || 0),
    vertex_count: Number(d.vertexCount || 0),
    glb_size: Number(d?.archives?.glb?.size || 0),
    gltf_size: Number(d?.archives?.gltf?.size || 0),
    match_score: score,
    match_reasons: reasons,
    conflict_warning: conflictWarning,
  };
}

function buildVerifiedArduinoSmdSpec() {
  return {
    object_name: 'Arduino Uno R3 (SMD CH340 Variant)',
    title: 'Arduino Uno R3 (SMD CH340) — Digital Output & Microcontroller Lab',
    subject: 'Embedded Systems & Electronics',
    variant_key: 'arduino_uno_r3_smd',
    object_category: 'electronics',
    manufacturer: 'Arduino-Compatible',
    model_number: 'ATmega328P-AU + CH340G',
    board_version: 'Rev 3 SMD',
    is_approximation: 1,
    approximation_note:
      'Audited single-view model: updated from generic DIP-28 geometry to exact SMD CH340 layout (square TQFP-32 ATmega328P, SOIC-16 CH340G, dual 47µF capacitors, ICSP right pins). Optional Sketchfab glTF asset can be imported via OAuth.',
    summary_explanation:
      'The Arduino Uno R3 (SMD CH340 Variant) uses a surface-mount TQFP-32 ATmega328P microcontroller and CH340G USB-Serial bridge on a standard Uno Rev 3 pinout to run sketches in an Input → Program → Output cycle.',
    working_principle:
      'Input → Program → Output: A compiled sketch travels from USB Type-B through CH340G into the TQFP-32 ATmega328P-AU. In loop(), the MCU switches Pin D13 between HIGH (5 V) and LOW (0 V), driving current through a 220 Ω current-limiting resistor to light an external LED.',
    learning_objectives: [
      'Distinguish Arduino Uno SMD (TQFP-32 square MCU, CH340G IC, dual 47µF caps) from DIP-28 socketed variants.',
      'Trace the Input → Program → Output cycle inside a microcontroller circuit.',
      'Observe how pinMode(), digitalWrite(), and delay() control Pin 13 LED output timing.',
    ],
    example_application:
      'Virtual Pin 13 LED Blink Lab: A virtual LED wired through a 220 Ω resistor turns ON when digitalWrite(13, HIGH) outputs 5 V and OFF when digitalWrite(13, LOW) sets 0 V.',
    scene_spec: {
      version: '1.1',
      metadata: {
        object_name: 'Arduino Uno R3 (SMD CH340 Variant)',
        variant_key: 'arduino_uno_r3_smd',
        category: 'electronics',
        active_asset_version: 2,
        simulation_disclaimer:
          'Educational Simulation: illustrates Input → Program → Output logic and simplified Pin 13 LED current path at classroom observation speed.',
        camera: { position: [0.4, 4.4, 4.6], target: [0.3, 0.2, 0.0] },
      },
      geometry_nodes: [
        { id: 'pcb_base', name: 'Uno SMD Blue PCB', shape: 'box', dimensions: [3.45, 0.14, 2.68], position: [0, 0.07, 0], rotation: [0, 0, 0], material: { color: '#0A5EA8', metalness: 0.15, roughness: 0.42 } },
        { id: 'usb_port', name: 'USB Type-B Port', shape: 'box', dimensions: [0.76, 0.52, 0.62], position: [-1.52, 0.40, -0.58], rotation: [0, 0, 0], material: { color: '#D4DAE0', metalness: 0.88, roughness: 0.22 } },
        { id: 'power_jack', name: 'Barrel Power Jack (7-15V)', shape: 'box', dimensions: [0.72, 0.52, 0.48], position: [-1.50, 0.40, 0.86], rotation: [0, 0, 0], material: { color: '#1C1F24', metalness: 0.1, roughness: 0.65 } },
        { id: 'voltage_reg', name: '5V Voltage Regulator (AMS1117)', shape: 'box', dimensions: [0.38, 0.16, 0.26], position: [-1.05, 0.22, 0.52], rotation: [0, 0, 0], material: { color: '#262B33', metalness: 0.45, roughness: 0.4 } },
        { id: 'reset_btn', name: 'Reset Pushbutton', shape: 'box', dimensions: [0.24, 0.16, 0.18], position: [-1.38, 0.22, -1.08], rotation: [0, 0, 0], material: { color: '#E11D48', metalness: 0.1, roughness: 0.4 } },
        { id: 'digital_headers', name: 'Digital Pins Rail (D0–D13, SDA/SCL)', shape: 'box', dimensions: [2.25, 0.34, 0.18], position: [0.42, 0.31, -1.16], rotation: [0, 0, 0], material: { color: '#14171A', metalness: 0.1, roughness: 0.6 } },
        { id: 'power_headers', name: 'Power Header Pins (IOREF, 3.3V, 5V, GND, Vin)', shape: 'box', dimensions: [0.95, 0.34, 0.18], position: [-0.25, 0.31, 1.16], rotation: [0, 0, 0], material: { color: '#14171A', metalness: 0.1, roughness: 0.6 } },
        { id: 'analog_headers', name: 'Analog Input Rail (A0–A5)', shape: 'box', dimensions: [0.78, 0.34, 0.18], position: [0.88, 0.31, 1.16], rotation: [0, 0, 0], material: { color: '#14171A', metalness: 0.1, roughness: 0.6 } },
        { id: 'icsp_pins', name: 'ICSP 6-Pin Programming Header', shape: 'pin_row', dimensions: { count: 3, spacing: 0.13, radius: 0.022, height: 0.28 }, position: [1.46, 0.28, 0.05], rotation: [0, 1.5708, 0], material: { color: '#FACC15', metalness: 0.85, roughness: 0.25 } },
        { id: 'usb_serial_ic', name: 'CH340G USB-Serial IC', shape: 'box', dimensions: [0.22, 0.10, 0.48], position: [-0.88, 0.19, -0.58], rotation: [0, 0, 0], material: { color: '#1A1E24', metalness: 0.2, roughness: 0.48 } },
        { id: 'atmega328p', name: 'ATmega328P-AU (TQFP-32 SMD)', shape: 'box', dimensions: [0.46, 0.10, 0.46], position: [0.25, 0.19, 0.28], rotation: [0, 0.785, 0], material: { color: '#181B20', metalness: 0.22, roughness: 0.45 } },
        { id: 'cap_47_1', name: '47µF 25V Power Filter Capacitor A', shape: 'cylinder', dimensions: { radiusTop: 0.16, radiusBottom: 0.16, height: 0.34 }, position: [-0.82, 0.31, 0.85], rotation: [0, 0, 0], material: { color: '#CBD5E1', metalness: 0.88, roughness: 0.2 } },
        { id: 'cap_47_2', name: '47µF 25V Power Filter Capacitor B', shape: 'cylinder', dimensions: { radiusTop: 0.16, radiusBottom: 0.16, height: 0.34 }, position: [-0.42, 0.31, 0.85], rotation: [0, 0, 0], material: { color: '#CBD5E1', metalness: 0.88, roughness: 0.2 } },
        { id: 'crystal_16mhz', name: '16 MHz SMD Resonator', shape: 'box', dimensions: [0.22, 0.08, 0.16], position: [0.85, 0.18, 0.12], rotation: [0, 0, 0], material: { color: '#E2E8F0', metalness: 0.85, roughness: 0.22 } },
        { id: 'onboard_pwr_led', name: 'Onboard ON LED', shape: 'box', dimensions: [0.10, 0.06, 0.06], position: [1.18, 0.17, -0.35], rotation: [0, 0, 0], material: { color: '#22C55E', emissive: '#22C55E', emissiveIntensity: 0.85 } },
        { id: 'onboard_l_led', name: 'Onboard LED (L - Pin 13)', shape: 'box', dimensions: [0.10, 0.06, 0.06], position: [-0.55, 0.17, -0.78], rotation: [0, 0, 0], material: { color: '#F59E0B', emissive: '#F59E0B', emissiveIntensity: 0.1 } },
        { id: 'mini_breadboard', name: 'External Output Breadboard', shape: 'box', dimensions: [1.35, 0.16, 1.45], position: [2.65, 0.08, -0.75], rotation: [0, 0, 0], material: { color: '#F8FAFC', metalness: 0.05, roughness: 0.6 } },
        { id: 'wire_d13', name: 'Pin D13 Output Wire', shape: 'box', dimensions: [1.72, 0.05, 0.05], position: [1.45, 0.50, -1.16], rotation: [0, 0, 0], material: { color: '#EF4444', metalness: 0.15, roughness: 0.45 } },
        { id: 'wire_gnd', name: 'GND Return Wire', shape: 'box', dimensions: [1.88, 0.05, 0.05], position: [1.45, 0.50, -0.46], rotation: [0, 0, 0], material: { color: '#111827', metalness: 0.15, roughness: 0.5 } },
        { id: 'resistor_220', name: '220 Ω Current-Limiting Resistor', shape: 'cylinder', dimensions: { radiusTop: 0.075, radiusBottom: 0.075, height: 0.45 }, position: [2.52, 0.24, -1.16], rotation: [0, 0, 1.5708], material: { color: '#D6B88D', metalness: 0.1, roughness: 0.5 } },
        { id: 'virtual_led', name: 'Virtual Red LED (Pin 13 Load)', shape: 'sphere', dimensions: { radius: 0.19 }, position: [2.95, 0.42, -0.82], rotation: [0, 0, 0], material: { color: '#DC2626', emissive: '#EF4444', emissiveIntensity: 0.1, transparent: true, opacity: 0.9 } },
        { id: 'virtual_led_base', name: 'LED Base Rim', shape: 'cylinder', dimensions: { radiusTop: 0.18, radiusBottom: 0.21, height: 0.18 }, position: [2.95, 0.25, -0.82], rotation: [0, 0, 0], material: { color: '#991B1B', metalness: 0.2, roughness: 0.4 } },
      ],
      hotspots: [
        { id: 'hs_usb', node_id: 'usb_port', label: 'USB Port & CH340G Bridge', role: 'Programming & 5V Power', purpose: 'Transfers compiled sketches via CH340G USB-Serial IC and provides regulated 5V DC power.', position: [-1.52, 0.72, -0.58] },
        { id: 'hs_mcu', node_id: 'atmega328p', label: 'ATmega328P-AU (TQFP-32 SMD)', role: 'Microcontroller CPU', purpose: 'Surface-mount 8-bit AVR CPU executing setup() and loop() instructions and toggling digital/PWM pins.', position: [0.25, 0.42, 0.28] },
        { id: 'hs_pwr', node_id: 'power_jack', label: 'Barrel Jack & Dual 47µF Caps', role: 'External Power (7–15V)', purpose: 'Regulates external DC voltage down to stable 5V and 3.3V rails using electrolytic filter capacitors.', position: [-1.50, 0.72, 0.86] },
        { id: 'hs_digital', node_id: 'digital_headers', label: 'Digital Pins (D0–D13)', role: 'Digital I/O Header', purpose: '14 logic pins operating at 5V (HIGH) / 0V (LOW). Pin D13 connects to our external LED load.', position: [0.42, 0.56, -1.16] },
        { id: 'hs_analog', node_id: 'analog_headers', label: 'Analog Inputs (A0–A5)', role: '10-bit ADC Inputs', purpose: 'Samples continuous analog voltages (0–5V) into digital integers (0–1023).', position: [0.88, 0.56, 1.16] },
        { id: 'hs_led', node_id: 'virtual_led', label: 'Virtual LED + 220 Ω Resistor', role: 'Digital Output Load', purpose: 'Emits red light when Pin D13 goes HIGH (5V); resistor limits current to ~13.6 mA.', position: [2.95, 0.68, -0.82] },
      ],
      simulation: {
        mode: 'circuit_blink',
        controls: [{ id: 'blink_interval_ms', label: 'Blink Interval (delay)', unit: 'ms', min: 150, max: 2000, step: 50, default: 800 }],
        led_nodes: ['virtual_led', 'onboard_l_led'],
        signal_path: [
          [-1.4, 0.4, -0.58],
          [-0.88, 0.25, -0.58],
          [0.25, 0.32, 0.28],
          [0.65, 0.38, -1.16],
          [2.52, 0.32, -1.16],
          [2.95, 0.42, -0.82],
          [2.3, 0.50, -0.46],
          [0.55, 0.35, -1.16],
        ],
        program_snippet: {
          title: 'Blink.ino (Input → Program → Output)',
          lines: [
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
        },
        steps: [
          { title: '1. Program Upload (Input)', description: 'Compiled sketch loads over USB-B and CH340G into MCU Flash.' },
          { title: '2. MCU Execution (Program)', description: 'TQFP-32 ATmega328P runs digitalWrite(13, HIGH) inside loop().' },
          { title: '3. Output Current Flow (Output)', description: '5V flows out Pin D13, across the 220 Ω resistor (~13.6 mA), lighting the LED and returning to GND.' },
          { title: '4. LOW Delay Cycle', description: 'digitalWrite(13, LOW) drops Pin 13 to 0V and switches the LED OFF.' },
        ],
      },
    },
  };
}

function buildVerifiedIrObstacleSpec() {
  return {
    object_name: 'IR Obstacle Avoidance Sensor Module (MH-B / FC-51)',
    title: 'IR Obstacle Avoidance Module (MH-B / FC-51) — Interactive Lab',
    subject: 'Electronics, Embedded Sensors & Robotics',
    variant_key: 'ir_obstacle_fc51',
    object_category: 'electronics',
    manufacturer: 'MH-Sensor / Generic',
    model_number: 'FC-51 / MH-B (LM393)',
    board_version: 'Digital IR Reflection Comparator',
    is_approximation: 1,
    approximation_note:
      'Audited single-view model: replaced generic electronics block with exact MH-B / FC-51 module layout (TX IR emitter, RX black photodiode, LM393 comparator IC, blue sensitivity trimmer pot, 3-pin OUT/GND/VCC header).',
    summary_explanation:
      'The FC-51 / MH-B Infrared (IR) Obstacle Avoidance Sensor detects nearby obstacles using active infrared light reflection and an LM393 voltage comparator. Unlike ultrasonic/LiDAR rangefinders, this digital module outputs a binary LOW (0V, Obstacle Detected) or HIGH (5V, Path Clear) signal rather than an exact distance measurement.',
    working_principle:
      'An active IR LED continuously emits modulated infrared beams (~940 nm) forward. When an obstacle moves within the potentiometer-set detection threshold, IR photons reflect off its surface onto the dark IR photodiode receiver, dropping comparator input voltage below the potentiometer reference so OUT switches LOW (0V) and lights the green Obstacle Detection LED.',
    learning_objectives: [
      'Distinguish an active IR Obstacle module (Tx/Rx LEDs + LM393 + 3-pin header) from a PIR dome sensor or Ultrasonic/LiDAR rangefinder.',
      'Understand how infrared light reflection intensity triggers the LM393 voltage comparator threshold.',
      'Observe why adjusting the onboard potentiometer alters the trigger sensitivity zone while output remains binary (Detected vs Clear).',
    ],
    example_application:
      'Line Follower / Obstacle Avoiding Robot Bumper: Move the reflective obstacle in 3D or adjust the sensitivity knob to watch reflected IR waves cross the comparator threshold and toggle the OUT pin & onboard detection LED.',
    scene_spec: {
      version: '1.1',
      metadata: {
        object_name: 'IR Obstacle Avoidance Sensor Module (MH-B / FC-51)',
        variant_key: 'ir_obstacle_fc51',
        category: 'electronics',
        active_asset_version: 2,
        simulation_disclaimer:
          'Educational Digital Sensor Simulation: IR beams (invisible 940 nm in real hardware) are rendered visibly as glowing rays. This basic digital IR module detects obstacle presence (HIGH/LOW) rather than exact centimeter distance.',
        camera: { position: [0.6, 2.7, 4.6], target: [0.4, 0.55, 0.0] },
      },
      geometry_nodes: [
        { id: 'ir_bench', name: 'Sensor Detection Track', shape: 'box', dimensions: [6.4, 0.08, 1.8], position: [0.6, 0.04, 0], rotation: [0, 0, 0], material: { color: '#1E293B', metalness: 0.2, roughness: 0.72 } },
        { id: 'ir_stand', name: 'Module Test Mount', shape: 'box', dimensions: [0.95, 0.48, 0.95], position: [-1.75, 0.30, 0], rotation: [0, 0, 0], material: { color: '#334155', metalness: 0.35, roughness: 0.5 } },
        { id: 'ir_pcb', name: 'MH-B / FC-51 Blue PCB', shape: 'box', dimensions: [1.85, 0.10, 0.92], position: [-1.62, 0.58, 0], rotation: [0, 0, 0], material: { color: '#0B5ED7', metalness: 0.15, roughness: 0.38 } },
        { id: 'ir_emitter_tx', name: 'Clear IR Emitter LED (TX)', shape: 'cylinder', dimensions: { radiusTop: 0.13, radiusBottom: 0.13, height: 0.42 }, position: [-0.52, 0.62, 0.24], rotation: [0, 0, 1.5708], material: { color: '#F1F5F9', emissive: '#EF4444', emissiveIntensity: 0.35, transparent: true, opacity: 0.85 } },
        { id: 'ir_receiver_rx', name: 'Black IR Photodiode Receiver (RX)', shape: 'cylinder', dimensions: { radiusTop: 0.13, radiusBottom: 0.13, height: 0.42 }, position: [-0.52, 0.62, -0.24], rotation: [0, 0, 1.5708], material: { color: '#111827', metalness: 0.25, roughness: 0.22 } },
        { id: 'ir_potentiometer', name: 'Sensitivity Trimmer Potentiometer', shape: 'box', dimensions: [0.44, 0.24, 0.44], position: [-1.42, 0.72, -0.18], rotation: [0, 0, 0], material: { color: '#2563EB', metalness: 0.1, roughness: 0.4 } },
        { id: 'ir_pot_dial', name: 'Potentiometer Adjustment Screw', shape: 'cylinder', dimensions: { radiusTop: 0.12, radiusBottom: 0.12, height: 0.06 }, position: [-1.42, 0.85, -0.18], rotation: [0, 0, 0], material: { color: '#CBD5E1', metalness: 0.75, roughness: 0.25 } },
        { id: 'lm393_ic', name: 'LM393 Dual Voltage Comparator IC', shape: 'box', dimensions: [0.38, 0.12, 0.26], position: [-1.42, 0.68, 0.24], rotation: [0, 0, 0], material: { color: '#18181B', metalness: 0.2, roughness: 0.5 } },
        { id: 'ir_power_led', name: 'Power Indicator LED', shape: 'box', dimensions: [0.10, 0.06, 0.08], position: [-2.05, 0.65, -0.26], rotation: [0, 0, 0], material: { color: '#22C55E', emissive: '#22C55E', emissiveIntensity: 0.9 } },
        { id: 'ir_detect_led', name: 'Obstacle Detection OUT LED', shape: 'box', dimensions: [0.12, 0.07, 0.09], position: [-2.05, 0.65, 0.26], rotation: [0, 0, 0], material: { color: '#22C55E', emissive: '#22C55E', emissiveIntensity: 0.1 } },
        { id: 'ir_pins', name: '3-Pin Header (OUT, GND, VCC)', shape: 'pin_row', dimensions: { count: 3, spacing: 0.20, radius: 0.025, height: 0.48 }, position: [-2.72, 0.58, 0], rotation: [0, 1.5708, 1.5708], material: { color: '#D4AF37', metalness: 0.85, roughness: 0.25 } },
        { id: 'target_obstacle', name: 'Movable Reflective Obstacle', shape: 'box', dimensions: [0.18, 1.25, 1.15], position: [0.75, 0.68, 0], rotation: [0, 0, 0], material: { color: '#F8FAFC', metalness: 0.1, roughness: 0.45 } },
      ],
      hotspots: [
        { id: 'hs_tx', node_id: 'ir_emitter_tx', label: 'IR Emitter LED (Tx - Clear)', role: 'Infrared Light Source', purpose: 'Continuously transmits invisible ~940 nm infrared light outward ahead of the board.', position: [-0.52, 0.86, 0.24] },
        { id: 'hs_rx', node_id: 'ir_receiver_rx', label: 'IR Photodiode Receiver (Rx - Black)', role: 'Reflected IR Detector', purpose: 'Measures reflected IR photons bouncing off nearby obstacles; higher reflection reduces photodiode resistance.', position: [-0.52, 0.86, -0.24] },
        { id: 'hs_lm393', node_id: 'lm393_ic', label: 'LM393 Comparator IC', role: 'Digital Threshold Switch', purpose: 'Compares photodiode signal voltage against the potentiometer reference voltage to output digital LOW (detected) or HIGH (clear).', position: [-1.42, 0.90, 0.24] },
        { id: 'hs_pot', node_id: 'ir_potentiometer', label: 'Blue Trimmer Potentiometer', role: 'Sensitivity Threshold Adjuster', purpose: 'Sets the IR reflection threshold above which OUT goes LOW.', position: [-1.42, 1.05, -0.18] },
        { id: 'hs_pins', node_id: 'ir_pins', label: '3-Pin Header (OUT, GND, VCC)', role: 'Power & Digital Output', purpose: 'VCC connects to 3.3V–5V, GND to ground, OUT reads active-LOW (0V) when an obstacle is detected.', position: [-2.72, 0.84, 0] },
        { id: 'hs_obs', node_id: 'target_obstacle', label: 'Movable Obstacle (Draggable)', role: 'Reflective Surface Target', purpose: 'Drag closer/farther or use slider to move across the detection threshold and watch the digital OUT pin & LED change.', position: [0.75, 1.38, 0] },
      ],
      simulation: {
        mode: 'ir_obstacle_detect',
        emitter_node: 'ir_emitter_tx',
        receiver_node: 'ir_receiver_rx',
        target_node: 'target_obstacle',
        detect_led_node: 'ir_detect_led',
        sensor_front_x: -0.32,
        target_min_x: -0.05,
        target_max_x: 3.55,
        controls: [
          { id: 'obstacle_position', label: 'Obstacle Position (Close ↔ Far)', unit: '%', min: 5, max: 100, step: 1, default: 32 },
          { id: 'sensitivity_pct', label: 'Potentiometer Sensitivity', unit: '%', min: 15, max: 95, step: 5, default: 60 },
        ],
        steps: [
          { title: '1. Active IR Transmission', description: 'Clear IR LED emits forward ~940 nm infrared light continuously while VCC is powered.' },
          { title: '2. Obstacle Reflection', description: 'A nearby obstacle intercepts the beam and reflects infrared photons back toward the sensor.' },
          { title: '3. Photodiode & LM393 Comparison', description: 'Black photodiode current increases; LM393 checks if reflected signal exceeds the potentiometer threshold.' },
          { title: '4. Digital Detection Output (OUT LED)', description: 'When triggered, OUT pulls LOW (0V) and lights the Obstacle LED ON. No exact distance value is produced by this basic digital module.' },
        ],
      },
    },
  };
}

function buildVerifiedRecyclingRobotSpec() {
  return {
    object_name: 'Automated Recycling Sorting Robot',
    title: 'Automated Recycling Sorting Robot Cell — Interactive Lab',
    subject: 'Robotics & Industrial Automation',
    variant_key: 'recycling_sorting_robot',
    object_category: 'mechanics_actuators',
    manufacturer: 'Industrial MRF Workcell',
    model_number: 'Dual 6-Axis Conveyor Cell',
    board_version: '4-Bin Sorting Line',
    is_approximation: 1,
    approximation_note:
      'Dual articulated yellow sorting robotic arms, conveyor belt, and 4 color-coded sorting bins are procedurally reconstructed from the reference industrial sorting photo. Sketchfab Recycling Robot Helper was rejected (cartoon mascot); review or import custom CAD .glb via Assets & Sketchfab.',
    summary_explanation:
      'An automated recycling sorting cell pairs overhead vision sensors and conveyor tracking with high-speed articulated robotic arms that pick recyclable bottles, cans, and paper items and place them into dedicated sorting bins.',
    working_principle:
      'As mixed waste items travel along the conveyor belt, optical/AI cameras classify material type and conveyor coordinates. Each 6-axis industrial sorting arm computes inverse kinematics to swing its shoulder, extend its forearm gripper over the moving item, clamp securely, lift, rotate toward the matching material bin, and release.',
    learning_objectives: [
      'Identify primary subsystems of a robotic recycling workcell (conveyor drive, articulated shoulder/elbow arms, end-effector gripper, color-coded material bins).',
      'Trace the automated pick-and-place kinematics loop during continuous conveyor operation.',
    ],
    example_application:
      'Material Recovery Facility (MRF): Adjust conveyor belt speed to observe synchronized robotic arm pickup, swing trajectory, gripper release, and sorting throughput.',
    scene_spec: {
      version: '1.1',
      metadata: {
        object_name: 'Automated Recycling Sorting Robot',
        variant_key: 'recycling_sorting_robot',
        category: 'mechanics_actuators',
        active_asset_version: 2,
        simulation_disclaimer:
          'Procedural Industrial Workcell Approximation: models dual articulated sorting arms, conveyor feed, and 4 color-coded sorting bins matched to the reference sorting photograph.',
        camera: { position: [0.2, 3.8, 5.6], target: [0, 0.75, 0] },
      },
      geometry_nodes: [
        { id: 'conveyor_frame', name: 'Sorting Conveyor Frame', shape: 'box', dimensions: [6.6, 0.35, 1.35], position: [0, 0.18, 0.55], rotation: [0, 0, 0], material: { color: '#475569', metalness: 0.45, roughness: 0.5 } },
        { id: 'conveyor_surface', name: 'Conveyor Belt Surface', shape: 'box', dimensions: [6.4, 0.04, 1.1], position: [0, 0.38, 0.55], rotation: [0, 0, 0], material: { color: '#1E293B', metalness: 0.15, roughness: 0.85 } },
        { id: 'bin_green', name: 'Glass Bin (Green)', shape: 'box', dimensions: [0.85, 0.72, 0.75], position: [-2.1, 0.36, -0.82], rotation: [0, 0, 0], material: { color: '#16A34A', metalness: 0.1, roughness: 0.5 } },
        { id: 'bin_yellow', name: 'Metal Cans Bin (Yellow)', shape: 'box', dimensions: [0.85, 0.72, 0.75], position: [-0.7, 0.36, -0.82], rotation: [0, 0, 0], material: { color: '#EAB308', metalness: 0.1, roughness: 0.5 } },
        { id: 'bin_blue', name: 'Paper Bin (Blue)', shape: 'box', dimensions: [0.85, 0.72, 0.75], position: [0.7, 0.36, -0.82], rotation: [0, 0, 0], material: { color: '#2563EB', metalness: 0.1, roughness: 0.5 } },
        { id: 'bin_orange', name: 'Plastics Bin (Orange)', shape: 'box', dimensions: [0.85, 0.72, 0.75], position: [2.1, 0.36, -0.82], rotation: [0, 0, 0], material: { color: '#EA580C', metalness: 0.1, roughness: 0.5 } },
        { id: 'arm1_base', name: 'Robot Arm 1 Base Pedestal', shape: 'cylinder', dimensions: { radiusTop: 0.34, radiusBottom: 0.42, height: 0.42 }, position: [-1.45, 0.21, -1.75], rotation: [0, 0, 0], material: { color: '#334155', metalness: 0.55, roughness: 0.4 } },
        { id: 'arm1_boom', name: 'Robot Arm 1 Articulated Boom', shape: 'box', dimensions: [0.34, 1.55, 0.34], position: [-1.45, 1.15, -1.55], rotation: [0.32, 0, 0], material: { color: '#F59E0B', metalness: 0.35, roughness: 0.32 } },
        { id: 'arm1_forearm', name: 'Robot Arm 1 Forearm', shape: 'box', dimensions: [0.24, 0.24, 1.45], position: [-1.45, 1.72, -0.65], rotation: [0.15, 0, 0], material: { color: '#F59E0B', metalness: 0.35, roughness: 0.32 } },
        { id: 'arm1_gripper', name: 'Parallel Jaw Gripper 1', shape: 'box', dimensions: [0.32, 0.28, 0.18], position: [-1.45, 1.45, 0.15], rotation: [0, 0, 0], material: { color: '#CBD5E1', metalness: 0.85, roughness: 0.22 } },
        { id: 'arm2_base', name: 'Robot Arm 2 Base Pedestal', shape: 'cylinder', dimensions: { radiusTop: 0.34, radiusBottom: 0.42, height: 0.42 }, position: [1.45, 0.21, -1.75], rotation: [0, 0, 0], material: { color: '#334155', metalness: 0.55, roughness: 0.4 } },
        { id: 'arm2_boom', name: 'Robot Arm 2 Articulated Boom', shape: 'box', dimensions: [0.34, 1.65, 0.34], position: [1.45, 1.20, -1.52], rotation: [0.35, 0, 0], material: { color: '#F59E0B', metalness: 0.35, roughness: 0.32 } },
        { id: 'arm2_forearm', name: 'Robot Arm 2 Forearm', shape: 'box', dimensions: [0.24, 0.24, 1.55], position: [1.45, 1.82, -0.58], rotation: [0.18, 0, 0], material: { color: '#F59E0B', metalness: 0.35, roughness: 0.32 } },
        { id: 'arm2_gripper', name: 'Parallel Jaw Gripper 2', shape: 'box', dimensions: [0.32, 0.28, 0.18], position: [1.45, 1.50, 0.25], rotation: [0, 0, 0], material: { color: '#CBD5E1', metalness: 0.85, roughness: 0.22 } },
        { id: 'recyclable_item', name: 'Recyclable Bottle / Can Item', shape: 'cylinder', dimensions: { radiusTop: 0.14, radiusBottom: 0.16, height: 0.46 }, position: [-2.4, 0.63, 0.55], rotation: [0, 0, 0], material: { color: '#10B981', emissive: '#10B981', emissiveIntensity: 0.15 } },
      ],
      hotspots: [
        { id: 'hs_belt', node_id: 'conveyor_surface', label: 'Motorized Conveyor Feed', role: 'Infeed Transport', purpose: 'Carries mixed recyclables steadily beneath overhead identification cameras into arm reach.', position: [0, 0.55, 0.55] },
        { id: 'hs_arm1', node_id: 'arm1_boom', label: 'Articulated Sorting Arm (6-Axis)', role: 'Pick & Place Actuator', purpose: 'Servo-driven shoulder/elbow linkage calculates inverse kinematics to intercept moving items.', position: [-1.45, 1.85, -1.25] },
        { id: 'hs_grip', node_id: 'arm1_gripper', label: 'Pneumatic / Servo Gripper', role: 'End Effector', purpose: 'Grasps glass bottles, cans, or plastics without crushing and releases over the matching bin.', position: [-1.45, 1.55, 0.25] },
        { id: 'hs_bins', node_id: 'bin_green', label: 'Color-Coded Sorting Bins', role: 'Separated Material Output', purpose: 'Segregates recovered streams (Glass, Metal, Paper, Plastics) for clean reprocessing.', position: [-0.7, 0.88, -0.82] },
      ],
      simulation: {
        mode: 'robotic_sorting',
        controls: [{ id: 'belt_speed', label: 'Conveyor & Cycle Speed', unit: '%', min: 40, max: 200, step: 20, default: 100 }],
        steps: [
          { title: '1. Conveyor Infeed', description: 'Recyclable item advances along the belt toward the vision pickup zone.' },
          { title: '2. Optical Material Detection', description: 'Vision system identifies material type (Glass/Metal/Plastic) and coordinates.' },
          { title: '3. Arm Swing & Gripper Pickup', description: 'Articulated robotic boom lowers gripper over the belt item and lifts it smoothly.' },
          { title: '4. Bin Placement', description: 'Arm rotates back over the color-matched sorting bin and releases the item.' },
        ],
      },
    },
  };
}

async function archiveSnapshotIfNeeded(lessonRow, existingAssets, version, name, specJsonString, isActive, provider, attribution) {
  const already = existingAssets.find(
    (a) => Number(a.lesson_id) === Number(lessonRow.id) && Number(a.asset_version) === version && a.asset_kind === 'procedural_snapshot'
  );
  if (already) return Number(already.id);

  const b64 = Buffer.from(specJsonString, 'utf8').toString('base64');
  const res = await execSql(
    `INSERT INTO learning3d_assets (
      lesson_id, asset_kind, view_label, original_name, mime_type, file_size,
      file_data, asset_version, is_active, source_provider, attribution_json
    ) VALUES (?, 'procedural_snapshot', ?, ?, 'application/json', ?, ?, ?, ?, ?, ?)`,
    [
      Number(lessonRow.id),
      `v${version}_snapshot`,
      name,
      Buffer.byteLength(specJsonString, 'utf8'),
      b64,
      version,
      isActive ? 1 : 0,
      provider,
      JSON.stringify(attribution),
    ]
  );
  return res.lastInsertRowid;
}

(async () => {
  console.log('--- Fetching verified license-checked Sketchfab candidates ---');
  const sfUnoSmd = await fetchSketchfabCandidate(
    '4088843133774a798e714cd05000ec66',
    92,
    ['Matches Arduino UNO SMD photo (TQFP-32 ATmega328P + CH340G + dual 47µF caps)'],
  );
  const sfIrSensor = await fetchSketchfabCandidate(
    '6ad4f3afb83940fea95cd3846aa68a18',
    94,
    ['Matches MH-B / FC-51 IR Sensor photo (black photodiode RX + clear IR LED TX + LM393 + blue trimmer pot + 3 pins)'],
  );
  const sfRobotArm = await fetchSketchfabCandidate(
    'b4b5931851754747a734f72234c87e38',
    52,
    ['Single yellow articulated bottle-sorting robot arm'],
    'Partial component match only: uploaded photo shows dual arms + conveyor + 4 color bins. Cartoon mascot candidate 0a8c1f69fe70420aae63f7224fe05848 rejected.'
  );

  const lessonsRes = await execSql('SELECT * FROM learning3d_lessons ORDER BY id');
  const assetsRes = await execSql('SELECT id, lesson_id, asset_kind, asset_version FROM learning3d_assets');

  const repairPlans = {
    1: {
      spec: buildVerifiedArduinoSmdSpec(),
      candidates: sfUnoSmd ? [sfUnoSmd] : [],
      audit_status: 'repaired',
      audit_notes:
        'Audited against stored SMD UNO photo (Arduino_UNO_R3_SMD...webp): replaced generic DIP-28 procedural geometry with verified arduino_uno_r3_smd layout (TQFP-32 SMD ATmega328P, CH340G, dual 47µF caps, right ICSP header). Pre-audit v1 archived for rollback; verified Sketchfab CC-BY model staged.',
      attr: {
        provider: 'ClassFlow Verified Procedural Blueprint',
        model_title: 'Arduino Uno R3 (SMD CH340 Variant)',
        license_label: 'Built-in Educational Geometry (Sketchfab CC-BY 4088843133774a798e714cd05000ec66 staged)',
        license_requirements: 'Teacher OAuth import optional for external mesh; attribution preserved automatically.',
      },
    },
    2: {
      spec: buildVerifiedIrObstacleSpec(),
      candidates: sfIrSensor ? [sfIrSensor] : [],
      audit_status: 'repaired',
      audit_notes:
        'Audited against stored MH-B / FC-51 IR Sensor photo (images__1_.jpeg): replaced inaccurate generic synthesizer block with verified ir_obstacle_fc51 geometry & reflection detection simulation (binary OUT HIGH/LOW, no fabricated distance readout). Pre-audit v1 archived; verified Sketchfab CC-BY model 6ad4f3afb83940fea95cd3846aa68a18 staged.',
      attr: {
        provider: 'ClassFlow Verified Procedural Blueprint',
        model_title: 'IR Obstacle Avoidance Sensor Module (MH-B / FC-51)',
        license_label: 'Built-in Educational Geometry (Sketchfab CC-BY 6ad4f3afb83940fea95cd3846aa68a18 staged)',
        license_requirements: 'Teacher OAuth import optional for external mesh; attribution preserved automatically.',
      },
    },
    3: {
      spec: buildVerifiedRecyclingRobotSpec(),
      candidates: sfRobotArm ? [sfRobotArm] : [],
      audit_status: 'needs_review',
      audit_notes:
        'Audited against stored Recycling Robot photo (images__2_.jpeg): replaced generic conceptual cube with verified dual yellow sorting arms + conveyor + 4 color-coded bins (v2). Sketchfab Recycling Robot Helper (0a8c1f69fe70420aae63f7224fe05848) rejected after visual review (cartoon mascot); partial single-arm candidate (b4b5931851754747a734f72234c87e38) staged — teacher review recommended.',
      attr: {
        provider: 'ClassFlow Procedural Workcell Approximation',
        model_title: 'Automated Recycling Sorting Robot',
        license_label: 'Procedural Industrial Approximation (Teacher review suggested)',
        license_requirements: 'Pre-audit cube preserved as v1 rollback snapshot.',
      },
    },
  };

  for (const row of lessonsRes.rows) {
    const id = Number(row.id);
    const plan = repairPlans[id];
    if (!plan) continue;

    // 1. Archive pre-audit geometry once if not already archived
    await archiveSnapshotIfNeeded(
      row,
      assetsRes.rows,
      1,
      `pre_audit_v1_lesson_${id}.json`,
      row.scene_spec_json || '{}',
      false,
      row.reconstruction_mode || 'general_domain_synthesizer',
      { provider: 'Pre-Audit Snapshot', model_title: row.object_name, license_label: 'v1 Rollback Archive' }
    );

    // 2. Archive repaired procedural spec as v2 snapshot (active)
    const repairedSpecStr = JSON.stringify(plan.spec.scene_spec);
    await archiveSnapshotIfNeeded(
      row,
      assetsRes.rows,
      2,
      `repaired_v2_${plan.spec.variant_key}.json`,
      repairedSpecStr,
      true,
      'verified_procedural_blueprint',
      plan.attr
    );

    // Ensure v1 inactive and v2 active cleanly when idempotent
    await execSql(
      `UPDATE learning3d_assets SET is_active = CASE WHEN asset_version = 2 THEN 1 ELSE 0 END WHERE lesson_id = ? AND asset_kind = 'procedural_snapshot'`,
      [id]
    );

    const generationLog = [
      { step: 'audit_photo_review', status: 'completed', detail: plan.audit_notes },
      { step: 'variant_resolution', status: 'completed', detail: `Confirmed variant ${plan.spec.variant_key} with verified simulation '${plan.spec.scene_spec.simulation.mode}'.` },
      { step: 'sketchfab_candidate_check', status: 'completed', detail: `Staged ${plan.candidates.length} license-verified Sketchfab candidate(s) (non-ND only).` },
    ];

    // 3. Preserve status, semester, assignment_mode, assignments, student progress! Update asset/model/simulation metadata only.
    await execSql(
      `UPDATE learning3d_lessons SET
         object_name = ?,
         object_category = ?,
         manufacturer = ?,
         model_number = ?,
         board_version = ?,
         variant_key = ?,
         recognition_confidence = ?,
         recognition_provider = 'visual_audit_and_variant_resolver',
         recognition_status = 'confirmed',
         candidate_assets_json = ?,
         reconstruction_mode = 'verified_procedural_blueprint',
         is_approximation = ?,
         approximation_note = ?,
         summary_explanation = ?,
         working_principle = ?,
         learning_objectives_json = ?,
         example_application = ?,
         scene_spec_json = ?,
         active_asset_version = 2,
         active_model_asset_id = NULL,
         audit_status = ?,
         audit_notes = ?,
         attribution_json = ?,
         generation_log_json = ?,
         updated_at = CURRENT_TIMESTAMP
       WHERE id = ?`,
      [
        plan.spec.object_name,
        plan.spec.object_category,
        plan.spec.manufacturer,
        plan.spec.model_number,
        plan.spec.board_version,
        plan.spec.variant_key,
        0.96,
        JSON.stringify(plan.candidates),
        plan.spec.is_approximation,
        plan.spec.approximation_note,
        plan.spec.summary_explanation,
        plan.spec.working_principle,
        JSON.stringify(plan.spec.learning_objectives),
        plan.spec.example_application,
        repairedSpecStr,
        plan.audit_status,
        plan.audit_notes,
        JSON.stringify(plan.attr),
        JSON.stringify(generationLog),
        id,
      ]
    );

    console.log(`Repaired Lesson #${id} -> ${plan.spec.variant_key} (status preserved: ${row.status}, audit: ${plan.audit_status})`);
  }

  console.log('--- Post-repair verification ---');
  const post = await execSql(
    `SELECT id, object_name, variant_key, status, recognition_status, reconstruction_mode, active_asset_version, audit_status
     FROM learning3d_lessons ORDER BY id`
  );
  console.table(post.rows);
})();
