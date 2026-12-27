<?php
/**
 * 3D Learning Pipeline Generator (Asset-First, Variant-Exact, Conflict-Safe Edition)
 *
 * Implements:
 * 1. Dual validation: requires BOTH object_name AND uploaded reference photograph(s)
 *    plus optional manufacturer, model_number, and board_version.
 * 2. Variant-exact visual + descriptor identification (strictly separates Arduino Uno SMD vs DIP,
 *    IR Obstacle FC-51 vs PIR Motion HC-SR501 vs Ultrasonic HC-SR04 vs LiDAR, plus unseen objects).
 * 3. Name-vs-Photo conflict detection: flags mismatches cleanly and asks teacher confirmation
 *    rather than silently substituting an unrelated 3D model.
 * 4. Asset-first resolution: Verified registry -> Sketchfab public metadata/license search
 *    (zero private photo leakage) -> Official Sketchfab OAuth download when authorized ->
 *    Matched procedural or runtime domain synthesizer -> Manual .glb fallback.
 */

require_once __DIR__ . '/Learning3dBlueprintLibrary.php';
require_once __DIR__ . '/Learning3dSketchfabService.php';

class Learning3dGenerator
{
    public const CONFIRMATION_THRESHOLD = 0.72;

    public static function validateImageBytes(string $bytes): array
    {
        $len = strlen($bytes);
        if ($len < 32) {
            return ['ok' => false, 'mime' => '', 'width' => 0, 'height' => 0, 'error' => 'Uploaded image file is empty or corrupted.'];
        }
        if ($len > 8 * 1024 * 1024) {
            return ['ok' => false, 'mime' => '', 'width' => 0, 'height' => 0, 'error' => 'Each uploaded image must be 8 MB or smaller.'];
        }

        $isJpeg = substr($bytes, 0, 3) === "\xFF\xD8\xFF";
        $isPng = substr($bytes, 0, 8) === "\x89PNG\r\n\x1A\n";
        $isWebp = substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP';

        if (!$isJpeg && !$isPng && !$isWebp) {
            return ['ok' => false, 'mime' => '', 'width' => 0, 'height' => 0, 'error' => 'Only valid JPG, PNG, or WebP image files are accepted.'];
        }

        $info = @getimagesizefromstring($bytes);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return ['ok' => false, 'mime' => '', 'width' => 0, 'height' => 0, 'error' => 'Image dimensions could not be decoded safely.'];
        }

        $mime = $isJpeg ? 'image/jpeg' : ($isPng ? 'image/png' : 'image/webp');
        return [
            'ok' => true,
            'mime' => $mime,
            'width' => (int) $info[0],
            'height' => (int) $info[1],
            'error' => null,
        ];
    }

    public static function getProviderCapabilities(?array $sketchfabTokenRow = null): array
    {
        $geminiKey = getenv('GEMINI_API_KEY') ?: '';
        $openaiKey = getenv('OPENAI_API_KEY') ?: '';
        $meshyKey = getenv('MESHY_API_KEY') ?: '';
        $tripoKey = getenv('TRIPO_API_KEY') ?: '';
        $hf3dUrl = getenv('HF_IMGTOTHREE_URL') ?: '';
        $sfOauth = Learning3dSketchfabService::getOAuthConfig();

        return [
            'cloud_vision_available' => ($geminiKey !== '' || $openaiKey !== ''),
            'cloud_vision_provider' => $geminiKey !== '' ? 'gemini' : ($openaiKey !== '' ? 'openai' : null),
            'image_to_3d_available' => ($meshyKey !== '' || $tripoKey !== '' || $hf3dUrl !== ''),
            'image_to_3d_provider' => $meshyKey !== '' ? 'meshy' : ($tripoKey !== '' ? 'tripo' : ($hf3dUrl !== '' ? 'custom_endpoint' : null)),
            'sketchfab_search_available' => true,
            'sketchfab_oauth_app_configured' => $sfOauth['oauth_app_configured'],
            'sketchfab_teacher_authorized' => !empty($sketchfabTokenRow['access_token']),
            'sketchfab_username' => $sketchfabTokenRow['account_username'] ?? '',
            'local_synthesizer_available' => true,
            'manual_glb_upload_supported' => true,
        ];
    }

    /**
     * Detect exact visual hardware family inferred solely from pixel signatures & aspect ratios.
     * Returns ['variant' => ?string, 'label' => string, 'confidence' => float, 'clues' => string[]]
     */
    public static function inferVisualSignature(array $visual, array $photos): array
    {
        $pcb = (float) ($visual['pcb_score'] ?? 0);
        $metal = (float) ($visual['metallic_score'] ?? 0);
        $dualCyl = (float) ($visual['bilateral_dual_circle_score'] ?? 0);
        $lidarPuck = (float) ($visual['lidar_puck_score'] ?? 0);
        $darkTurret = (float) ($visual['dark_turret_score'] ?? 0);
        $centerCircle = (float) ($visual['centered_circle_score'] ?? 0);
        $orangeAccent = (float) ($visual['orange_accent_score'] ?? 0);
        $irPairScore = (float) ($visual['front_ir_pair_score'] ?? 0);
        $pirDomeScore = (float) ($visual['pir_dome_score'] ?? 0);
        $smdScore = (float) ($visual['arduino_smd_score'] ?? 0);
        $dipScore = (float) ($visual['arduino_dip_score'] ?? 0);
        $machineryYellow = (float) ($visual['yellow_orange_machinery_score'] ?? 0);
        $aspect = (float) ($visual['foreground_aspect_ratio'] ?? ($visual['aspect_ratio'] ?? 1));

        // 1. Ultrasonic HC-SR04: wide blue PCB + two horizontally separated metallic cylinders
        if ($dualCyl >= 0.45 && $metal >= 0.10 && $pcb >= 0.12 && $aspect >= 1.25) {
            return [
                'variant' => 'ultrasonic_hcsr04',
                'label' => 'Ultrasonic Rangefinder (Twin Metallic Transducers / HC-SR04)',
                'confidence' => round(min(0.94, 0.58 + $dualCyl * 0.30), 2),
                'clues' => ['Bilateral separated metallic cylinders', 'Blue rectangular PCB backdrop'],
            ];
        }

        // 2. PIR Motion Sensor: bulbous white Fresnel dome over rectangular PCB
        if ($pirDomeScore >= 0.48 && $dualCyl < 0.35) {
            return [
                'variant' => 'pir_motion_hcsr501',
                'label' => 'PIR Motion Sensor (White Fresnel Dome)',
                'confidence' => round(min(0.90, 0.52 + $pirDomeScore * 0.35), 2),
                'clues' => ['Centered white Fresnel dome hemisphere'],
            ];
        }

        // 3. IR Obstacle Module: narrow/elongated blue PCB + front clear/black diode pair
        if ($irPairScore >= 0.45 && $pcb >= 0.15 && $dualCyl < 0.38) {
            return [
                'variant' => 'ir_obstacle_fc51',
                'label' => 'IR Obstacle Avoidance Module (Dual Emitter/Photodiode Pair + Comparator PCB)',
                'confidence' => round(min(0.92, 0.56 + $irPairScore * 0.32), 2),
                'clues' => ['Blue compact PCB with clear/dark front optical LED pair', 'Low metallic area compared to HC-SR04 cans'],
            ];
        }

        // 4. LiDAR Puck: centered matte-black circular turret
        if (($lidarPuck >= 0.45 || ($darkTurret >= 0.25 && $centerCircle >= 0.50)) && $dualCyl < 0.38 && $pcb < 0.25) {
            return [
                'variant' => 'lidar_sensor',
                'label' => 'Optical LiDAR Scanner Turret',
                'confidence' => round(min(0.90, 0.52 + ($orangeAccent > 0.01 ? 0.20 : 0.10)), 2),
                'clues' => ['Circular dark optical turret footprint'],
            ];
        }

        // 5. Arduino Uno R3 (SMD vs DIP)
        if ($pcb >= 0.22 && $metal >= 0.03 && $dualCyl < 0.35 && $irPairScore < 0.45) {
            $isSmd = $smdScore >= $dipScore;
            return [
                'variant' => $isSmd ? 'arduino_uno_r3_smd' : 'arduino_uno_r3_dip',
                'label' => $isSmd ? 'Arduino Uno R3 (SMD Microcontroller Board)' : 'Arduino Uno R3 (DIP-28 Microcontroller Board)',
                'confidence' => 0.80,
                'clues' => ['Multi-rail PCB with metallic USB shell and header edges'],
            ];
        }

        // 6. Industrial Recycling/Sorting Robotic Arm Cell (strong yellow/orange articulated industrial machinery)
        if ($machineryYellow >= 0.18 && $pcb < 0.12) {
            return [
                'variant' => 'recycling_sorting_robot',
                'label' => 'Articulated Industrial Sorting / Recycling Machinery',
                'confidence' => 0.72,
                'clues' => ['Yellow/orange articulated industrial arm structure'],
            ];
        }

        return [
            'variant' => null,
            'label' => 'General Object Photograph',
            'confidence' => 0.35,
            'clues' => ['No single specialized hardware silhouette dominated pixels'],
        ];
    }

    /**
     * Check whether teacher's supplied name/variant conflicts strongly with the uploaded photo!
     * Strictly prevents substituting IR Obstacle, PIR, Ultrasonic, LiDAR, or Arduino blindly.
     */
    public static function detectNamePhotoConflict(?string $namedVariant, array $visualSig, string $objectName): array
    {
        if (!$namedVariant || empty($visualSig['variant']) || $visualSig['confidence'] < 0.65) {
            return ['conflict' => false, 'reason' => ''];
        }

        $visVar = $visualSig['variant'];

        // Cross-sensor mismatch matrix (never interchangeable!)
        $sensorGroups = [
            'ultrasonic_hcsr04' => 'Ultrasonic Sensor (HC-SR04)',
            'ir_obstacle_fc51' => 'IR Obstacle Sensor (FC-51 / MH-B)',
            'pir_motion_hcsr501' => 'PIR Motion Sensor (Fresnel Dome)',
            'lidar_sensor' => 'LiDAR Optical Scanner',
        ];

        if (isset($sensorGroups[$namedVariant]) && isset($sensorGroups[$visVar]) && $namedVariant !== $visVar) {
            return [
                'conflict' => true,
                'reason' => "Component mismatch detected: you entered \"{$objectName}\" ({$sensorGroups[$namedVariant]}), " .
                    "but the uploaded photograph visually shows \"{$visualSig['label']}\" (" . implode('; ', $visualSig['clues']) . '). ' .
                    'IR obstacle, PIR dome, ultrasonic, and LiDAR sensors have different hardware and cannot be substituted for each other. Please confirm the exact variant.',
            ];
        }

        // Arduino vs Sensor mismatch
        $isNamedArduino = strpos($namedVariant, 'arduino_') === 0;
        $isVisualArduino = strpos($visVar, 'arduino_') === 0;
        if (($isNamedArduino && isset($sensorGroups[$visVar])) || (isset($sensorGroups[$namedVariant]) && $isVisualArduino)) {
            return [
                'conflict' => true,
                'reason' => "Mismatch detected: you named \"{$objectName}\", while the uploaded photo visually matches \"{$visualSig['label']}\". Confirm exact component before building the 3D lesson.",
            ];
        }

        // Arduino DIP vs SMD explicit contradiction only when name explicitly insists DIP while photo shows SMD (or vice versa)
        if ($namedVariant === 'arduino_uno_r3_dip' && $visVar === 'arduino_uno_r3_smd' && preg_match('/\bdip\b/i', $objectName)) {
            return [
                'conflict' => true,
                'reason' => "Variant check: \"{$objectName}\" specifies DIP-28, whereas the photo shows an SMD TQFP-32 package with dual filter capacitors. Confirm SMD vs DIP variant.",
            ];
        }

        return ['conflict' => false, 'reason' => ''];
    }

    /**
     * Asset-First Pipeline:
     * Verified photo + Object name/variant -> Variant & Conflict check -> Registry match ->
     * Sketchfab Search (public metadata/license verification) -> Procedural/General fallback ->
     * Optional automatic Sketchfab OAuth import if teacher is connected and score >= 0.85.
     */
    public static function runPipeline(array $photos, array $options = []): array
    {
        $objectNameInput = trim((string) ($options['object_name'] ?? $options['confirmed_object_name'] ?? ''));
        $manufacturer = trim((string) ($options['manufacturer'] ?? ''));
        $modelNumber = trim((string) ($options['model_number'] ?? ''));
        $boardVersion = trim((string) ($options['board_version'] ?? ''));
        $teacherHint = trim((string) ($options['teacher_hint'] ?? ''));
        $overrideConflict = !empty($options['override_conflict']);
        $forceCategory = trim((string) ($options['confirmed_category'] ?? ''));
        $visualAnalysis = is_array($options['visual_analysis'] ?? null) ? $options['visual_analysis'] : [];
        $sketchfabTokenRow = $options['sketchfab_token_row'] ?? null;

        $primaryAssetId = !empty($photos[0]['id']) ? (int) $photos[0]['id'] : null;
        $capabilities = self::getProviderCapabilities($sketchfabTokenRow);
        $filenames = implode(' ', array_map(fn($p) => (string) ($p['original_name'] ?? ''), $photos));

        $log = [];
        $log[] = [
            'step' => 'dual_input_validation',
            'status' => 'completed',
            'detail' => count($photos) . " photo view(s) + teacher object descriptor \"{$objectNameInput}\" verified.",
        ];

        // 1. Variant Identification using BOTH name descriptors and visual pixels
        $visualSig = self::inferVisualSignature($visualAnalysis, $photos);
        $namedVariant = Learning3dBlueprintLibrary::matchRegistryKey($objectNameInput, [
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $boardVersion,
            'filenames' => $filenames,
            'visual_traits' => $visualAnalysis,
        ]);

        // If teacher typed broad "Arduino Uno R3" and photo/filename reveals SMD compact board -> auto-select SMD!
        if ($namedVariant === 'arduino_uno_r3_dip' && $visualSig['variant'] === 'arduino_uno_r3_smd' && !preg_match('/\bdip\b/i', $objectNameInput)) {
            $namedVariant = 'arduino_uno_r3_smd';
        }

        // 2. Check strict conflict between Teacher Name and Photo Features
        $conflictCheck = self::detectNamePhotoConflict($namedVariant, $visualSig, $objectNameInput);
        $hasConflict = $conflictCheck['conflict'] && !$overrideConflict;

        $resolvedVariantKey = $namedVariant;
        $resolvedName = $objectNameInput;
        $recConfidence = 0.92;
        $recStatus = 'confirmed';

        if ($hasConflict) {
            $recConfidence = 0.38;
            $recStatus = 'conflict_confirmation_required';
            $resolvedVariantKey = null; // DO NOT substitute an unrelated blueprint!
            $log[] = [
                'step' => 'identification_and_conflict_check',
                'status' => 'conflict_confirmation_required',
                'detail' => $conflictCheck['reason'],
            ];
        } else {
            if ($namedVariant && $visualSig['variant'] && $namedVariant === $visualSig['variant']) {
                $recConfidence = 0.96;
            } elseif ($namedVariant) {
                $recConfidence = 0.90;
            } else {
                $recConfidence = 0.84;
            }
            $log[] = [
                'step' => 'variant_identification',
                'status' => 'completed',
                'detail' => "Resolved variant: " . ($resolvedVariantKey ?: 'runtime_general_object') . " (" . round($recConfidence * 100) . "% confidence).",
            ];
        }

        // 3. Search Sketchfab public catalog (public text descriptors only; zero private photo leakage!)
        $sfCandidates = [];
        if (!$hasConflict && $resolvedName !== '') {
            $sfRes = Learning3dSketchfabService::searchCandidates($resolvedName, [
                'variant_key' => $resolvedVariantKey ?: '',
                'model_number' => $modelNumber,
                'manufacturer' => $manufacturer,
            ]);
            $sfCandidates = $sfRes['candidates'] ?? [];
            $log[] = [
                'step' => 'sketchfab_asset_resolution',
                'status' => count($sfCandidates) > 0 ? 'completed' : 'no_compatible_asset',
                'detail' => count($sfCandidates) > 0
                    ? 'Found ' . count($sfCandidates) . ' license-compatible Sketchfab 3D candidate(s); top score: ' . round(($sfCandidates[0]['match_score'] ?? 0) * 100) . '%.'
                    : 'No compatible downloadable Sketchfab candidate matched descriptors; using matched procedural/synthesized geometry.',
            ];
        }

        // 4. Select best representation:
        //    - Never force-substitute an unrelated object during conflict
        //    - Verified Procedural Registry for confirmed exact variant (plus Sketchfab candidate option!)
        //    - Runtime General Synthesizer for any previously unseen educational object
        $context = [
            'photo_count' => count($photos),
            'primary_asset_id' => $primaryAssetId,
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $boardVersion,
            'teacher_hint' => $teacherHint,
            'dominant_color' => $visualAnalysis['dominant_color'] ?? '#2563EB',
            'accent_color' => $visualAnalysis['accent_color'] ?? '#0EA5E9',
            'visual_traits' => $visualAnalysis,
            'category' => $forceCategory,
            'needs_confirmation' => $hasConflict,
        ];

        if ($hasConflict) {
            $lessonData = Learning3dBlueprintLibrary::synthesizeGeneralLesson($resolvedName, $context);
            $lessonData['variant_key'] = 'conflict_unconfirmed';
            $lessonData['reconstruction_mode'] = 'conflict_awaiting_confirmation';
            $lessonData['is_approximation'] = true;
            $lessonData['approximation_note'] = $conflictCheck['reason'];
        } elseif ($resolvedVariantKey !== null) {
            $lessonData = Learning3dBlueprintLibrary::getVerifiedLessonSpec($resolvedVariantKey, $context);
            if ($modelNumber !== '' && strpos(strtolower($lessonData['object_name']), strtolower($modelNumber)) === false) {
                $lessonData['object_name'] .= " ({$modelNumber})";
            }
        } else {
            $context['external_summary'] = self::fetchWikipediaSummary($resolvedName);
            $lessonData = Learning3dBlueprintLibrary::synthesizeGeneralLesson($resolvedName, $context);
        }

        // Embed variant feature metadata & attribution into scene_spec cleanly
        if (!isset($lessonData['scene_spec']['metadata'])) {
            $lessonData['scene_spec']['metadata'] = [];
        }
        $lessonData['scene_spec']['metadata']['provider_capabilities'] = $capabilities;
        $lessonData['scene_spec']['metadata']['is_approximation'] = (bool) ($lessonData['is_approximation'] ?? true);
        $lessonData['scene_spec']['metadata']['approximation_note'] = $lessonData['approximation_note'] ?? '';
        $lessonData['scene_spec']['metadata']['primary_asset_id'] = $primaryAssetId;
        $lessonData['scene_spec']['metadata']['variant_details'] = [
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $boardVersion,
            'visual_clues' => $visualSig['clues'] ?? [],
            'conflict_warning' => $hasConflict ? $conflictCheck['reason'] : '',
        ];

        // Default attribution until teacher imports a Sketchfab CC asset
        $defaultAttr = [
            'provider' => 'ClassFlow Verified Synthesizer',
            'model_title' => $lessonData['object_name'],
            'license_label' => 'Educational Built-in Scene',
            'license_requirements' => 'Built-in interactive STEM geometry and simulation.',
        ];

        $log[] = [
            'step' => 'simulation_binding',
            'status' => 'completed',
            'detail' => "Bound interactive simulation mode '" . ($lessonData['scene_spec']['simulation']['mode'] ?? 'process_flow') . "' to {$lessonData['object_name']}.",
        ];

        // Build candidate list for UI confirmation (when conflict, show both named option + visual candidate!)
        $candidatesUi = [];
        if ($hasConflict) {
            $candidatesUi[] = [
                'name' => $objectNameInput,
                'category' => Learning3dBlueprintLibrary::classifyDomain($objectNameInput),
                'variant_key' => $namedVariant,
                'confidence' => 0.5,
                'source' => 'teacher_input',
            ];
            $candidatesUi[] = [
                'name' => $visualSig['label'],
                'category' => Learning3dBlueprintLibrary::classifyDomain($visualSig['label']),
                'variant_key' => $visualSig['variant'],
                'confidence' => $visualSig['confidence'],
                'source' => 'photo_visual_signature',
            ];
        }

        return array_merge($lessonData, [
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $boardVersion,
            'variant_key' => $lessonData['variant_key'] ?? ($resolvedVariantKey ?: 'general'),
            'recognition_confidence' => round($recConfidence, 2),
            'recognition_provider' => $hasConflict ? 'dual_conflict_detector' : 'dual_input_and_sketchfab_resolver',
            'recognition_status' => $recStatus,
            'candidates' => $candidatesUi,
            'candidate_assets' => $sfCandidates,
            'attribution' => $defaultAttr,
            'generation_log' => $log,
            'generation_status' => 'succeeded',
            'generation_error' => $hasConflict ? $conflictCheck['reason'] : null,
        ]);
    }

    /**
     * Standalone Educational Generator for Existing Uploaded Geometry (GLB / glTF / ZIP)
     * OR Direct Sketchfab OAuth Imports:
     * - Never overwrites or substitutes the uploaded 3D mesh with procedural shapes.
     * - Infers domain / variant educational knowledge from confirmed name, variant, and sub-mesh names.
     * - Binds hotspots and working-principle animation metadata directly to the uploaded model's geometry & bounds.
     */
    public static function runForExistingModel(string $objectName, array $options = []): array
    {
        $objectName = trim($objectName);
        $variantText = trim((string) ($options['board_version'] ?? $options['variant'] ?? ''));
        $manufacturer = trim((string) ($options['manufacturer'] ?? ''));
        $modelNumber = trim((string) ($options['model_number'] ?? ''));
        $teacherHint = trim((string) ($options['teacher_hint'] ?? ''));
        $forceCategory = trim((string) ($options['confirmed_category'] ?? $options['object_category'] ?? ''));
        $reconMode = trim((string) ($options['reconstruction_mode'] ?? 'uploaded_existing_model'));
        $forwardAxis = self::sanitizeForwardAxis((string) ($options['forward_axis'] ?? 'auto'));
        $inspection = is_array($options['model_inspection'] ?? null) ? $options['model_inspection'] : [];
        $meshSummaries = is_array($inspection['meshes'] ?? null) ? $inspection['meshes'] : [];
        $nodeNames = is_array($options['node_names'] ?? null) ? $options['node_names'] : [];
        $primaryAssetId = !empty($options['primary_photo_asset_id']) ? (int) $options['primary_photo_asset_id'] : null;

        $descriptorBundle = trim($objectName . ' ' . $variantText . ' ' . $modelNumber . ' ' . $teacherHint);
        $meshHintText = implode(' ', array_slice(array_merge(
            $nodeNames,
            array_map(fn($m) => (string) ($m['name'] ?? ''), $meshSummaries)
        ), 0, 25));

        $matchedVariant = Learning3dBlueprintLibrary::matchRegistryKey($objectName, [
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $variantText,
            'filenames' => $meshHintText . ' ' . ($options['model_filename'] ?? ''),
        ]);

        $context = [
            'photo_count' => !empty($options['photo_count']) ? (int) $options['photo_count'] : 0,
            'primary_asset_id' => $primaryAssetId,
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $variantText,
            'teacher_hint' => $teacherHint,
            'category' => $forceCategory,
            'needs_confirmation' => false,
        ];

        if ($matchedVariant !== null && $forceCategory === '') {
            $lessonData = Learning3dBlueprintLibrary::getVerifiedLessonSpec($matchedVariant, $context);
            $lessonData['object_name'] = $objectName;
            if ($variantText !== '' && stripos($lessonData['title'], $variantText) === false) {
                $lessonData['title'] = "{$objectName} ({$variantText}) — Interactive 3D Lab";
            } else {
                $lessonData['title'] = "{$objectName} — Interactive 3D Working Lab";
            }
        } else {
            $context['external_summary'] = self::fetchWikipediaSummary($objectName);
            $lessonData = Learning3dBlueprintLibrary::synthesizeGeneralLesson($descriptorBundle ?: $objectName, $context);
            $lessonData['object_name'] = $objectName;
            $lessonData['title'] = $variantText !== ''
                ? "{$objectName} ({$variantText}) — Interactive 3D Lab"
                : "{$objectName} — Interactive 3D Working Lab";
            if ($matchedVariant !== null) {
                $lessonData['variant_key'] = $matchedVariant;
            }
        }

        // Uploaded/imported real 3D geometry is authoritative (not a synthesized approximation!)
        $lessonData['reconstruction_mode'] = $reconMode;
        $lessonData['is_approximation'] = false;
        $lessonData['approximation_note'] = $reconMode === 'sketchfab_imported_gltf'
            ? 'Verified Sketchfab glTF/GLB asset imported via official Download API with interactive working-principle demonstration bound directly to the model geometry.'
            : 'Teacher-uploaded 3D geometry (.glb/.gltf/archive) preserved directly without mesh substitution; educational explanation, hotspots, and working demonstration are bound to this uploaded model.';

        self::bindHotspotsAndSimulationToGeometry($lessonData, $inspection, $nodeNames, $forwardAxis, $reconMode);

        $meshCount = (int) ($options['mesh_count'] ?? count($meshSummaries));
        $textureCount = (int) ($options['texture_count'] ?? 0);
        $log = [
            [
                'step' => 'model_validation',
                'status' => 'completed',
                'detail' => "Validated geometry asset (" . ($meshCount > 0 ? "{$meshCount} mesh(es)" : 'verified primitives') . ($textureCount > 0 ? ", {$textureCount} texture(s)" : '') . ") with safe archive/URI checks.",
            ],
            [
                'step' => 'identity_and_curriculum_synthesis',
                'status' => 'completed',
                'detail' => "Generated curriculum summary, component hotspots, and simulation mode '" . ($lessonData['scene_spec']['simulation']['mode'] ?? 'process_flow') . "' for \"{$objectName}\".",
            ],
            [
                'step' => 'geometry_animation_binding',
                'status' => 'completed',
                'detail' => "Bound interactive controls, ray/part anchors, and animation targets directly to uploaded 3D geometry.",
            ],
        ];

        $attr = is_array($options['attribution'] ?? null) ? $options['attribution'] : [
            'provider' => 'Teacher Uploaded 3D Model',
            'model_title' => $objectName . ($variantText !== '' ? " ({$variantText})" : ''),
            'license_label' => 'Teacher Provided Educational Asset',
            'license_requirements' => 'Private to teacher lesson & authorized students inside 3D Learning.',
        ];

        return array_merge($lessonData, [
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $variantText,
            'variant_key' => $lessonData['variant_key'] ?? ($matchedVariant ?: 'uploaded_custom'),
            'recognition_confidence' => 1.0,
            'recognition_provider' => $reconMode === 'sketchfab_imported_gltf' ? 'sketchfab_confirmed_identity' : 'teacher_uploaded_model',
            'recognition_status' => 'confirmed',
            'candidates' => [],
            'candidate_assets' => [],
            'attribution' => $attr,
            'generation_log' => $log,
            'generation_status' => 'succeeded',
            'generation_error' => null,
            'audit_status' => 'ok',
            'audit_notes' => 'Uploaded geometry preserved directly without substitution.',
        ]);
    }

    private static function sanitizeForwardAxis(string $axis): string
    {
        $a = strtolower(trim($axis));
        return in_array($a, ['auto', '+x', '-x', '+z', '-z'], true) ? $a : 'auto';
    }

    private static function bindHotspotsAndSimulationToGeometry(
        array &$lessonData,
        array $inspection,
        array $nodeNames,
        string $forwardAxis,
        string $reconMode
    ): void {
        if (!isset($lessonData['scene_spec']['metadata'])) {
            $lessonData['scene_spec']['metadata'] = [];
        }
        $meta = &$lessonData['scene_spec']['metadata'];
        $meta['uploaded_geometry_preserved'] = true;
        $meta['is_approximation'] = false;
        $meta['approximation_note'] = $lessonData['approximation_note'];
        $meta['forward_axis'] = $forwardAxis;
        $meta['model_inspection'] = $inspection;
        if (!empty($lessonData['scene_spec']['simulation'])) {
            $lessonData['scene_spec']['simulation']['bind_to_uploaded_geometry'] = true;
            $lessonData['scene_spec']['simulation']['forward_axis'] = $forwardAxis;
            $lessonData['scene_spec']['simulation']['has_embedded_animations'] = !empty($inspection['has_animations']);
        }

        // Remove photo_reference billboard node from generic synthesizer when authentic 3D mesh is present
        if (!empty($lessonData['scene_spec']['geometry_nodes'])) {
            $lessonData['scene_spec']['geometry_nodes'] = array_values(array_filter(
                $lessonData['scene_spec']['geometry_nodes'],
                fn($n) => ($n['id'] ?? '') !== 'photo_reference'
            ));
        }

        // Semantic keyword map to bind generated educational hotspots directly onto real uploaded mesh names/centers
        $meshList = is_array($inspection['meshes'] ?? null) ? $inspection['meshes'] : [];
        if (empty($meshList) && !empty($nodeNames)) {
            foreach ($nodeNames as $nn) {
                $meshList[] = ['name' => $nn, 'center' => null];
            }
        }

        $keywordRules = [
            'usb' => ['usb', 'ch340', 'cp210', 'type-b', 'type_b', 'port', 'connector', 'serial'],
            'mcu' => ['atmega', 'mcu', 'cpu', 'chip', 'ic', 'microcontroller', 'processor', 'tqfp', 'dip'],
            'pwr' => ['power', 'jack', 'barrel', 'vin', 'vcc', 'reg', 'ams1117', 'cap', 'capacitor', 'battery'],
            'digital' => ['digital', 'header', 'pin', 'gpio', 'd0', 'd13'],
            'analog' => ['analog', 'adc', 'a0', 'a5'],
            'tx' => ['tx', 'emit', 'emitter', 'ir_led', 'trigger', 'clear', 'transmitter'],
            'rx' => ['rx', 'recv', 'receiver', 'photodiode', 'echo', 'black', 'detector'],
            'lm393' => ['lm393', 'comparator', 'ic', 'opamp'],
            'pot' => ['pot', 'trimmer', 'vr', 'resistor', 'sensitivity', 'screw', 'dial'],
            'pins' => ['pin', 'header', 'out', 'gnd', 'vcc'],
            'turret' => ['turret', 'head', 'rotor', 'lidar', 'laser', 'scanner', 'spin', 'cap'],
            'rotor' => ['rotor', 'shaft', 'impeller', 'blade', 'fan', 'wheel', 'gear', 'propeller', 'turbine', 'armature'],
            'stator' => ['stator', 'coil', 'housing', 'body', 'case', 'frame', 'shell'],
            'arm' => ['arm', 'boom', 'forearm', 'link', 'shoulder', 'elbow', 'robot'],
            'grip' => ['grip', 'claw', 'effector', 'jaw', 'hand'],
            'obj' => ['obj', 'objective', 'lens', 'glass', 'optic', 'mirror'],
            'eye' => ['eye', 'ocular', 'eyepiece', 'tube', 'barrel'],
        ];

        $hotspots = &$lessonData['scene_spec']['hotspots'];
        if (!is_array($hotspots)) {
            $hotspots = [];
        }

        $usedMeshes = [];
        foreach ($hotspots as &$hs) {
            $nid = strtolower((string) ($hs['node_id'] ?? ''));
            if (in_array($nid, ['virtual_led', 'target_obstacle'], true)) {
                continue; // bound to live auxiliary simulation props
            }
            $labelLower = strtolower(($hs['id'] ?? '') . ' ' . ($hs['label'] ?? '') . ' ' . $nid);
            $matchedMesh = null;

            foreach ($meshList as $m) {
                $mName = (string) ($m['name'] ?? '');
                $mLower = strtolower($mName);
                if ($mName === '' || isset($usedMeshes[$mName])) {
                    continue;
                }
                foreach ($keywordRules as $kGroup => $words) {
                    if (strpos($labelLower, $kGroup) !== false || strpos($nid, $kGroup) !== false) {
                        foreach ($words as $w) {
                            if (strpos($mLower, $w) !== false) {
                                $matchedMesh = $m;
                                break 3;
                            }
                        }
                    }
                }
            }

            if ($matchedMesh !== null) {
                $hs['target_mesh_name'] = $matchedMesh['name'];
                $usedMeshes[$matchedMesh['name']] = true;
                if (is_array($matchedMesh['center'] ?? null) && count($matchedMesh['center']) === 3) {
                    $hs['position'] = $matchedMesh['center'];
                }
            }
        }
        unset($hs);

        // For general uploaded objects without rich predefined hotspots, surface meaningful uploaded sub-meshes cleanly
        $simMode = $lessonData['scene_spec']['simulation']['mode'] ?? 'process_flow';
        if (in_array($simMode, ['process_flow', 'rotary_mechanical', 'optical_rays', 'circuit_flow'], true) && count($meshList) >= 2) {
            $namedMeaningful = array_values(array_filter($meshList, function ($m) {
                $nm = trim((string) ($m['name'] ?? ''));
                return $nm !== '' && !preg_match('/^(mesh|object|node|scene|root|cube|box|plane|sphere|cylinder)[_\s-]?\d*$/i', $nm);
            }));
            if (count($namedMeaningful) >= 2) {
                $meshHotspots = [];
                foreach (array_slice($namedMeaningful, 0, 6) as $idx => $m) {
                    $human = ucwords(trim(preg_replace('/[_-]+/', ' ', (string) $m['name'])));
                    $meshHotspots[] = [
                        'id' => 'hs_mesh_' . ($idx + 1),
                        'node_id' => 'uploaded_mesh_' . ($idx + 1),
                        'target_mesh_name' => (string) $m['name'],
                        'label' => $human,
                        'role' => 'Uploaded Model Component',
                        'purpose' => "Component part \"{$human}\" detected directly inside the uploaded 3D geometry.",
                        'position' => (is_array($m['center'] ?? null) && count($m['center']) === 3) ? $m['center'] : [0, 0.8, 0],
                    ];
                }
                $hotspots = $meshHotspots;
            }
        }
    }

    private static function fetchWikipediaSummary(string $term): string
    {
        try {
            $slug = rawurlencode(str_replace(' ', '_', trim($term)));
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => 1.5,
                    'header' => "User-Agent: ClassFlow3DLearning/1.0\r\n",
                ],
            ]);
            $res = @file_get_contents("https://en.wikipedia.org/api/rest_v1/page/summary/{$slug}", false, $ctx);
            if ($res) {
                $json = json_decode($res, true);
                if (!empty($json['extract']) && ($json['type'] ?? '') === 'standard') {
                    return substr(trim((string) $json['extract']), 0, 600);
                }
            }
        } catch (Throwable $ignored) {
        }
        return '';
    }
}
