<?php
/**
 * 3D Learning Controller (Refined with Variant Identification, Sketchfab Official Download API & Versioned Rollback)
 */

require_once __DIR__ . '/../models/Learning3d.php';
require_once __DIR__ . '/../models/Student.php';
require_once __DIR__ . '/../utils/Learning3dGenerator.php';
require_once __DIR__ . '/../utils/Learning3dSketchfabService.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/JWTHandler.php';

class Learning3dController
{
    private static function requireAuth(): array
    {
        $headers = getClassFlowHeaders();
        $authHeader = $headers['Authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        $token = str_replace('Bearer ', '', $authHeader);
        $decoded = JWTHandler::validateToken($token);

        if (!$decoded) {
            Response::unauthorized('Invalid or missing authentication token');
        }
        return $decoded;
    }

    private static function requireTeacherOrAdmin(): array
    {
        $decoded = self::requireAuth();
        if (!in_array($decoded['role'], ['teacher', 'admin'], true)) {
            Response::forbidden('Only teachers or admins can manage 3D Learning lessons');
        }
        return $decoded;
    }

    private static function requireStudent(): array
    {
        $decoded = self::requireAuth();
        if ($decoded['role'] !== 'student') {
            Response::forbidden('Only students can access this 3D Learning student endpoint');
        }
        $studentModel = new Student();
        $student = $studentModel->findById($decoded['user_id']);
        if (!$student) {
            Response::unauthorized('Student account not found');
        }
        $decoded['student'] = $student;
        return $decoded;
    }

    private static function verifyTeacherCanManageLesson(array $decoded, $lesson): void
    {
        if (!$lesson) {
            Response::notFound('3D Learning lesson not found');
        }
        if ($decoded['role'] !== 'admin' && (int) $lesson['created_by_teacher_id'] !== (int) $decoded['user_id']) {
            Response::forbidden('You do not have permission to manage this 3D Learning lesson');
        }
    }

    private static function buildOAuthStateSecret(): string
    {
        return hash('sha256', (getenv('TURSO_AUTH_TOKEN') ?: 'classflow_l3d_state_key'));
    }

    private static function formatLessonForResponse(Learning3d $model, array $lesson, bool $isStudentViewer = false, ?array $sfTokenRow = null): array
    {
        $lessonId = (int) $lesson['id'];
        $assets = $model->getLessonAssetsMetadata($lessonId);
        $assignments = $isStudentViewer ? [] : $model->getAssignmentsForLesson($lessonId);

        $attribution = null;
        if (!empty($lesson['attribution_json'])) {
            $attribution = json_decode($lesson['attribution_json'], true);
        }

        return [
            'id' => $lessonId,
            'title' => $lesson['title'],
            'subject' => $lesson['subject'],
            'object_name' => $lesson['object_name'],
            'object_category' => $lesson['object_category'],
            'manufacturer' => $lesson['manufacturer'] ?? '',
            'model_number' => $lesson['model_number'] ?? '',
            'board_version' => $lesson['board_version'] ?? '',
            'variant_key' => $lesson['variant_key'] ?? '',
            'status' => $lesson['status'],
            'semester' => $lesson['semester'] !== null ? (int) $lesson['semester'] : null,
            'assignment_mode' => $lesson['assignment_mode'],
            'created_by_teacher_id' => (int) $lesson['created_by_teacher_id'],
            'teacher_name' => $lesson['teacher_name'] ?? null,
            'recognition_confidence' => (float) $lesson['recognition_confidence'],
            'recognition_provider' => $lesson['recognition_provider'],
            'recognition_status' => $lesson['recognition_status'],
            'teacher_hint' => $isStudentViewer ? '' : ($lesson['teacher_hint'] ?? ''),
            'candidates' => $isStudentViewer ? [] : (json_decode($lesson['candidates_json'] ?? '[]', true) ?: []),
            'candidate_assets' => $isStudentViewer ? [] : (json_decode($lesson['candidate_assets_json'] ?? '[]', true) ?: []),
            'reconstruction_mode' => $lesson['reconstruction_mode'],
            'is_approximation' => !empty($lesson['is_approximation']),
            'approximation_note' => $lesson['approximation_note'] ?? '',
            'summary_explanation' => $lesson['summary_explanation'] ?? '',
            'working_principle' => $lesson['working_principle'] ?? '',
            'learning_objectives' => json_decode($lesson['learning_objectives_json'] ?? '[]', true) ?: [],
            'example_application' => $lesson['example_application'] ?? '',
            'scene_spec' => json_decode($lesson['scene_spec_json'] ?? '{}', true) ?: [],
            'active_asset_version' => (int) ($lesson['active_asset_version'] ?? 1),
            'active_model_asset_id' => !empty($lesson['active_model_asset_id']) ? (int) $lesson['active_model_asset_id'] : null,
            'audit_status' => $lesson['audit_status'] ?? 'ok',
            'audit_notes' => $isStudentViewer ? '' : ($lesson['audit_notes'] ?? ''),
            'attribution' => $attribution,
            'generation_status' => $lesson['generation_status'] ?? 'succeeded',
            'generation_log' => $isStudentViewer ? [] : (json_decode($lesson['generation_log_json'] ?? '[]', true) ?: []),
            'generation_error' => $isStudentViewer ? null : ($lesson['generation_error'] ?? null),
            'provider_capabilities' => $isStudentViewer ? null : Learning3dGenerator::getProviderCapabilities($sfTokenRow),
            'assets' => array_map(fn($a) => [
                'id' => (int) $a['id'],
                'asset_kind' => $a['asset_kind'],
                'view_label' => $a['view_label'],
                'original_name' => $a['original_name'],
                'mime_type' => $a['mime_type'],
                'file_size' => (int) $a['file_size'],
                'width' => $a['width'] !== null ? (int) $a['width'] : null,
                'height' => $a['height'] !== null ? (int) $a['height'] : null,
                'asset_version' => (int) ($a['asset_version'] ?? 1),
                'is_active' => !empty($a['is_active']),
                'source_provider' => $a['source_provider'] ?? 'upload',
                'source_uid' => $a['source_uid'] ?? null,
                'attribution' => !empty($a['attribution_json']) ? json_decode($a['attribution_json'], true) : null,
            ], $assets),
            'assignments' => $assignments,
            'published_at' => $lesson['published_at'],
            'created_at' => $lesson['created_at'],
            'updated_at' => $lesson['updated_at'],
        ];
    }

    // ---- List Lessons ----

    public static function index(): void
    {
        $decoded = self::requireAuth();
        $model = new Learning3d();

        if ($decoded['role'] === 'student') {
            $studentAuth = self::requireStudent();
            $rows = $model->getAssignedPublishedLessonsForStudent(
                (int) $studentAuth['user_id'],
                (int) ($studentAuth['student']['semester'] ?? 0)
            );
            Response::success($rows);
        }

        if ($decoded['role'] === 'teacher') {
            $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
            Response::success([
                'lessons' => $model->getLessonsByTeacher((int) $decoded['user_id']),
                'capabilities' => Learning3dGenerator::getProviderCapabilities($sfTokenRow),
            ]);
        }

        if ($decoded['role'] === 'admin') {
            $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
            Response::success([
                'lessons' => $model->getAllLessons(),
                'capabilities' => Learning3dGenerator::getProviderCapabilities($sfTokenRow),
            ]);
        }

        Response::forbidden('Access denied');
    }

    public static function assignableStudents(): void
    {
        self::requireTeacherOrAdmin();
        $studentModel = new Student();
        $students = $studentModel->getAll();
        $sanitized = array_map(fn($s) => [
            'id' => (int) $s['id'],
            'name' => $s['name'],
            'email' => $s['email'],
            'enrollment_no' => $s['enrollment_no'],
            'semester' => (int) $s['semester'],
            'department' => $s['department'] ?? '',
        ], $students);
        Response::success($sanitized);
    }

    // ---- Upload Photo(s) + Object Name/Variant -> Pipeline ----

    public static function generate(): void
    {
        $decoded = self::requireTeacherOrAdmin();

        $objectName = trim((string) ($_POST['object_name'] ?? ''));
        if ($objectName === '' || strlen($objectName) < 2) {
            Response::validationError(['object_name' => 'Please enter the exact object or component name along with its reference photo.']);
        }

        $files = [];
        if (isset($_FILES['photos'])) {
            $names = $_FILES['photos']['name'];
            if (is_array($names)) {
                for ($i = 0; $i < count($names); $i++) {
                    if (!empty($_FILES['photos']['tmp_name'][$i]) && $_FILES['photos']['error'][$i] === UPLOAD_ERR_OK) {
                        $files[] = [
                            'name' => $_FILES['photos']['name'][$i],
                            'tmp_name' => $_FILES['photos']['tmp_name'][$i],
                            'view_label' => $i === 0 ? 'primary' : 'view_' . ($i + 1),
                        ];
                    }
                }
            } elseif (!empty($_FILES['photos']['tmp_name']) && $_FILES['photos']['error'] === UPLOAD_ERR_OK) {
                $files[] = [
                    'name' => $_FILES['photos']['name'],
                    'tmp_name' => $_FILES['photos']['tmp_name'],
                    'view_label' => 'primary',
                ];
            }
        } elseif (isset($_FILES['photo']) && !empty($_FILES['photo']['tmp_name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $files[] = [
                'name' => $_FILES['photo']['name'],
                'tmp_name' => $_FILES['photo']['tmp_name'],
                'view_label' => 'primary',
            ];
        }

        if (empty($files)) {
            Response::validationError(['photos' => 'Please upload at least one JPG, PNG, or WebP reference photograph.']);
        }
        if (count($files) > 5) {
            Response::validationError(['photos' => 'You may upload at most 5 views per object.']);
        }

        $validatedPhotos = [];
        foreach ($files as $f) {
            $bytes = @file_get_contents($f['tmp_name']);
            if ($bytes === false) {
                Response::error('Failed to read uploaded file.');
            }
            $check = Learning3dGenerator::validateImageBytes($bytes);
            if (!$check['ok']) {
                Response::validationError(['photos' => $check['error']]);
            }
            $orig = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $f['name']));
            $validatedPhotos[] = [
                'original_name' => $orig,
                'mime_type' => $check['mime'],
                'file_size' => strlen($bytes),
                'raw_bytes' => $bytes,
                'width' => $check['width'],
                'height' => $check['height'],
                'view_label' => $f['view_label'],
            ];
        }

        $manufacturer = trim((string) ($_POST['manufacturer'] ?? ''));
        $modelNumber = trim((string) ($_POST['model_number'] ?? ''));
        $boardVersion = trim((string) ($_POST['board_version'] ?? ''));
        $teacherHint = trim((string) ($_POST['hint'] ?? $_POST['teacher_hint'] ?? ''));
        $overrideConflict = !empty($_POST['override_conflict']);
        $semesterRaw = $_POST['semester'] ?? null;
        $semester = ($semesterRaw !== null && $semesterRaw !== '') ? (int) $semesterRaw : 1;

        $visualAnalysis = [];
        if (!empty($_POST['visual_analysis_json'])) {
            $va = json_decode((string) $_POST['visual_analysis_json'], true);
            if (is_array($va)) {
                $visualAnalysis = $va;
            }
        }

        $model = new Learning3d();
        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;

        $shellId = $model->createLesson([
            'title' => $objectName,
            'subject' => 'STEM',
            'object_name' => $objectName,
            'object_category' => 'general',
            'status' => 'draft',
            'semester' => $semester,
            'assignment_mode' => 'semester',
            'created_by_teacher_id' => (int) $decoded['user_id'],
            'recognition_confidence' => 0,
            'recognition_provider' => 'pending',
            'recognition_status' => 'needs_confirmation',
            'teacher_hint' => $teacherHint,
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $boardVersion,
            'scene_spec' => [],
            'generation_status' => 'processing',
        ]);

        foreach ($validatedPhotos as &$p) {
            $p['dominant_colors'] = $visualAnalysis['dominant_colors'] ?? [];
            $assetId = $model->addAsset($shellId, array_merge($p, [
                'asset_kind' => 'source_photo',
                'source_provider' => 'teacher_upload',
            ]));
            $p['id'] = $assetId;
        }
        unset($p);

        try {
            $generated = Learning3dGenerator::runPipeline($validatedPhotos, [
                'object_name' => $objectName,
                'manufacturer' => $manufacturer,
                'model_number' => $modelNumber,
                'board_version' => $boardVersion,
                'teacher_hint' => $teacherHint,
                'override_conflict' => $overrideConflict,
                'visual_analysis' => $visualAnalysis,
                'sketchfab_token_row' => $sfTokenRow,
            ]);

            $model->updateLesson($shellId, array_merge($generated, [
                'semester' => $semester,
                'assignment_mode' => 'semester',
                'teacher_hint' => $teacherHint,
            ]));

            $lesson = $model->findLessonById($shellId);
            Response::success(self::formatLessonForResponse($model, $lesson, false, $sfTokenRow), '3D Learning draft generated successfully', 201);
        } catch (\Throwable $e) {
            $model->deleteLesson($shellId);
            error_log('3D Learning generation error: ' . $e->getMessage());
            Response::error('Generation failed: ' . $e->getMessage(), 500);
        }
    }

    // ---- Confirm / Resolve Conflict & Regenerate ----

    public static function confirmAndRegenerate($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $objectName = trim((string) ($data['object_name'] ?? ''));
        if ($objectName === '') {
            Response::validationError(['object_name' => 'Please enter the confirmed object or variant name.']);
        }

        $category = trim((string) ($data['object_category'] ?? ''));
        $manufacturer = trim((string) ($data['manufacturer'] ?? $lesson['manufacturer'] ?? ''));
        $modelNumber = trim((string) ($data['model_number'] ?? $lesson['model_number'] ?? ''));
        $boardVersion = trim((string) ($data['board_version'] ?? $lesson['board_version'] ?? ''));
        $hint = trim((string) ($data['teacher_hint'] ?? $lesson['teacher_hint'] ?? ''));
        $overrideConflict = array_key_exists('override_conflict', $data) ? !empty($data['override_conflict']) : true;

        $photos = $model->getLessonPhotoRecordsForPipeline((int) $id);
        $visualAnalysis = [];
        if (!empty($photos[0]['dominant_colors_json'])) {
            $cols = json_decode($photos[0]['dominant_colors_json'], true);
            if (is_array($cols) && !empty($cols[0])) {
                $visualAnalysis['dominant_color'] = $cols[0];
                $visualAnalysis['accent_color'] = $cols[1] ?? $cols[0];
            }
        }

        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
        $generated = Learning3dGenerator::runPipeline($photos, [
            'object_name' => $objectName,
            'confirmed_object_name' => $objectName,
            'confirmed_category' => $category,
            'manufacturer' => $manufacturer,
            'model_number' => $modelNumber,
            'board_version' => $boardVersion,
            'teacher_hint' => $hint,
            'override_conflict' => $overrideConflict,
            'visual_analysis' => $visualAnalysis,
            'sketchfab_token_row' => $sfTokenRow,
        ]);

        // Preserve active imported 3D model only if teacher explicitly kept it, otherwise use newly resolved geometry until teacher imports
        if (!empty($lesson['active_model_asset_id']) && !empty($data['keep_active_model'])) {
            $generated['scene_spec']['metadata']['custom_model_asset_id'] = (int) $lesson['active_model_asset_id'];
            $generated['reconstruction_mode'] = $lesson['reconstruction_mode'];
        }

        $model->updateLesson((int) $id, array_merge($generated, [
            'semester' => $lesson['semester'] !== null ? (int) $lesson['semester'] : 1,
            'assignment_mode' => $lesson['assignment_mode'] ?? 'semester',
            'teacher_hint' => $hint,
            'audit_status' => 'ok',
            'audit_notes' => 'Regenerated after variant confirmation.',
        ]));

        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false, $sfTokenRow), '3D lesson regenerated for confirmed variant');
    }

    // ---- Sketchfab Search & Official OAuth Import ----

    public static function searchSketchfabCandidates($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $query = trim((string) ($data['query'] ?? $lesson['object_name']));
        $res = Learning3dSketchfabService::searchCandidates($query, [
            'variant_key' => $lesson['variant_key'] ?? '',
            'model_number' => $lesson['model_number'] ?? '',
            'manufacturer' => $lesson['manufacturer'] ?? '',
        ]);

        $candidates = $res['candidates'] ?? [];
        $model->updateCandidateAssets((int) $id, $candidates);
        Response::success(['candidates' => $candidates], 'Sketchfab candidates updated');
    }

    public static function importSketchfabCandidate($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $uid = trim((string) ($data['uid'] ?? ''));
        if ($uid === '') {
            Response::validationError(['uid' => 'Sketchfab model UID is required.']);
        }

        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']);
        if (!$sfTokenRow || empty($sfTokenRow['access_token'])) {
            Response::error('Sketchfab OAuth authorization is required before downloading assets. Click "Connect Sketchfab" first.', 401);
        }

        $dl = Learning3dSketchfabService::downloadModelArchive($uid, $sfTokenRow['access_token']);
        if (!$dl['ok']) {
            Response::error($dl['error'] ?: 'Failed to import Sketchfab archive', 422);
        }

        $sceneSpec = json_decode($lesson['scene_spec_json'] ?? '{}', true) ?: [];
        $newAssetId = $model->attachVersionedModelAsset(
            (int) $id,
            [
                'asset_kind' => $dl['asset_kind'],
                'view_label' => 'sketchfab_model',
                'original_name' => $dl['original_name'],
                'mime_type' => $dl['mime_type'],
                'file_size' => $dl['file_size'],
                'raw_bytes' => $dl['raw_bytes'],
                'width' => null,
                'height' => null,
                'source_provider' => 'sketchfab',
                'source_uid' => $uid,
            ],
            $sceneSpec,
            $dl['attribution'],
            'sketchfab_imported_gltf',
            "Imported official Sketchfab glTF/GLB asset {$uid} ({$dl['attribution']['license_label']})"
        );

        $updated = $model->findLessonById((int) $id);
        Response::success(
            self::formatLessonForResponse($model, $updated, false, $sfTokenRow),
            "Imported \"{$dl['attribution']['model_title']}\" as versioned asset #{$newAssetId}"
        );
    }

    // ---- Sketchfab OAuth Status, Authorize URL, Callback & Token Connection ----

    public static function sketchfabStatus(): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $row = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
        $cfg = Learning3dSketchfabService::getOAuthConfig();

        Response::success([
            'oauth_app_configured' => $cfg['oauth_app_configured'],
            'connected' => !empty($row['access_token']),
            'account_username' => $row['account_username'] ?? '',
            'updated_at' => $row['updated_at'] ?? null,
        ]);
    }

    public static function sketchfabAuthUrl(): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $host = $_SERVER['HTTP_HOST'] ?? 'class-flow-two.vercel.app';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $defaultRedirect = "{$scheme}://{$host}/api/3d-learning/sketchfab/callback";
        $cfg = Learning3dSketchfabService::getOAuthConfig($defaultRedirect);

        if (!$cfg['oauth_app_configured']) {
            Response::error('SKETCHFAB_CLIENT_ID / SKETCHFAB_CLIENT_SECRET are not configured in server environment. You can still authorize using your official Sketchfab OAuth/API Bearer token below.', 400);
        }

        $payload = base64_encode(json_encode([
            'tid' => (int) $decoded['user_id'],
            'ts' => time(),
            'nonce' => bin2hex(random_bytes(8)),
        ]));
        $sig = hash_hmac('sha256', $payload, self::buildOAuthStateSecret());
        $state = $payload . '.' . $sig;
        $url = Learning3dSketchfabService::getAuthorizationUrl($state, $cfg['redirect_uri']);

        Response::success(['authorize_url' => $url]);
    }

    public static function sketchfabCallback(): void
    {
        $code = trim((string) ($_GET['code'] ?? ''));
        $state = trim((string) ($_GET['state'] ?? ''));
        if ($code === '' || strpos($state, '.') === false) {
            header('Content-Type: text/html; charset=UTF-8');
            echo '<h3>Invalid Sketchfab OAuth callback parameters.</h3>';
            exit();
        }

        [$payloadB64, $sig] = explode('.', $state, 2);
        $expected = hash_hmac('sha256', $payloadB64, self::buildOAuthStateSecret());
        if (!hash_equals($expected, $sig)) {
            header('Content-Type: text/html; charset=UTF-8');
            echo '<h3>Sketchfab OAuth state verification failed.</h3>';
            exit();
        }

        $stateData = json_decode(base64_decode($payloadB64), true);
        $teacherId = (int) ($stateData['tid'] ?? 0);
        if ($teacherId <= 0 || time() - ((int) ($stateData['ts'] ?? 0)) > 900) {
            header('Content-Type: text/html; charset=UTF-8');
            echo '<h3>Expired Sketchfab OAuth state. Please retry from ClassFlow.</h3>';
            exit();
        }

        $host = $_SERVER['HTTP_HOST'] ?? 'class-flow-two.vercel.app';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $redirectUri = Learning3dSketchfabService::getOAuthConfig("{$scheme}://{$host}/api/3d-learning/sketchfab/callback")['redirect_uri'];
        $ex = Learning3dSketchfabService::exchangeCodeForToken($code, $redirectUri);
        if (!$ex['ok']) {
            header('Content-Type: text/html; charset=UTF-8');
            echo '<h3>' . htmlspecialchars($ex['error']) . '</h3>';
            exit();
        }

        $model = new Learning3d();
        $model->saveSketchfabToken($teacherId, $ex['access_token'], $ex['username'], $ex['refresh_token'], $ex['expires_at']);

        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html><body><script>window.opener&&window.opener.postMessage({type:"classflow_sketchfab_connected",username:' . json_encode($ex['username']) . '},"*");window.close();</script><p>Sketchfab connected (' . htmlspecialchars($ex['username']) . '). You may close this window.</p></body></html>';
        exit();
    }

    public static function saveSketchfabManualToken(): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $token = trim((string) ($data['access_token'] ?? ''));
        $verify = Learning3dSketchfabService::verifyAccessToken($token);
        if (!$verify['ok']) {
            Response::validationError(['access_token' => $verify['error'] ?: 'Invalid Sketchfab OAuth/API Bearer token.']);
        }

        $model = new Learning3d();
        $model->saveSketchfabToken((int) $decoded['user_id'], $token, $verify['username']);
        Response::success([
            'connected' => true,
            'account_username' => $verify['username'],
        ], 'Sketchfab account authorized for Download API');
    }

    public static function disconnectSketchfab(): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $model->deleteSketchfabToken((int) $decoded['user_id']);
        Response::success(['connected' => false], 'Sketchfab account disconnected');
    }

    // ---- Manual .GLB / .GLTF Fallback (Versioned) & Rollback ----

    public static function uploadCustomModel($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        if (!isset($_FILES['model']) || $_FILES['model']['error'] !== UPLOAD_ERR_OK) {
            Response::validationError(['model' => 'Please upload a valid .glb or .gltf 3D model file.']);
        }
        $bytes = @file_get_contents($_FILES['model']['tmp_name']);
        if ($bytes === false || strlen($bytes) < 16 || strlen($bytes) > 15 * 1024 * 1024) {
            Response::validationError(['model' => 'Model file must be non-empty and under 15 MB.']);
        }

        $orig = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $_FILES['model']['name']));
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $isGlb = substr($bytes, 0, 4) === 'glTF';
        if ($ext === 'glb' && !$isGlb) {
            Response::validationError(['model' => 'Invalid binary .glb file signature.']);
        }
        if ($ext === 'gltf') {
            $parsedGltf = json_decode($bytes, true);
            if (!is_array($parsedGltf) || empty($parsedGltf['asset']['version'])) {
                Response::validationError(['model' => 'Invalid .gltf JSON structure.']);
            }
        } elseif (!$isGlb) {
            Response::validationError(['model' => 'Only .glb or .gltf files are supported.']);
        }

        $mime = $isGlb ? 'model/gltf-binary' : 'model/gltf+json';
        $sceneSpec = json_decode($lesson['scene_spec_json'] ?? '{}', true) ?: [];
        $attribution = [
            'provider' => 'Teacher Custom Upload',
            'model_title' => $orig,
            'license_label' => 'Teacher Provided Educational Asset',
        ];

        $model->attachVersionedModelAsset(
            (int) $id,
            [
                'asset_kind' => 'custom_model_glb',
                'view_label' => 'custom_3d',
                'original_name' => $orig,
                'mime_type' => $mime,
                'file_size' => strlen($bytes),
                'raw_bytes' => $bytes,
                'width' => null,
                'height' => null,
                'source_provider' => 'custom_upload',
            ],
            $sceneSpec,
            $attribution,
            'custom_glb_with_educational_simulation',
            "Teacher uploaded verified 3D model {$orig}"
        );

        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false, $sfTokenRow), 'Versioned custom 3D model attached to lesson');
    }

    public static function rollbackAsset($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $targetAssetId = isset($data['asset_id']) && $data['asset_id'] !== 'procedural' ? (int) $data['asset_id'] : null;

        if (!$model->rollbackModelAsset((int) $id, $targetAssetId)) {
            Response::error('Failed to roll back to requested asset version', 400);
        }

        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false, $sfTokenRow), 'Lesson model rolled back safely');
    }

    // ---- Show, Update, Publish & Delete ----

    public static function show($id): void
    {
        $decoded = self::requireAuth();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);

        if ($decoded['role'] === 'student') {
            $studentAuth = self::requireStudent();
            if (!$lesson || ($lesson['status'] ?? '') !== 'published') {
                Response::notFound('3D Learning lesson not found');
            }
            $assigned = $model->isStudentAssignedToLesson(
                (int) $id,
                (int) $studentAuth['user_id'],
                (int) ($studentAuth['student']['semester'] ?? 0)
            );
            if (!$assigned) {
                Response::forbidden('You are not assigned to this 3D Learning lesson');
            }
            $payload = self::formatLessonForResponse($model, $lesson, true, null);
            $payload['student_progress'] = $model->getStudentProgress((int) $id, (int) $studentAuth['user_id']);
            Response::success($payload);
        }

        self::verifyTeacherCanManageLesson($decoded, $lesson);
        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
        Response::success(self::formatLessonForResponse($model, $lesson, false, $sfTokenRow));
    }

    public static function update($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $title = trim((string) ($data['title'] ?? $lesson['title']));
        if ($title === '') {
            Response::validationError(['title' => 'Lesson title cannot be empty.']);
        }

        $sceneSpec = isset($data['scene_spec']) && is_array($data['scene_spec'])
            ? $data['scene_spec']
            : (json_decode($lesson['scene_spec_json'] ?? '{}', true) ?: []);

        if (isset($data['hotspots']) && is_array($data['hotspots'])) {
            $sceneSpec['hotspots'] = $data['hotspots'];
        }
        if (isset($data['simulation_controls']) && is_array($data['simulation_controls'])) {
            if (!isset($sceneSpec['simulation'])) $sceneSpec['simulation'] = [];
            $sceneSpec['simulation']['controls'] = $data['simulation_controls'];
        }

        $model->updateLesson((int) $id, [
            'title' => $title,
            'subject' => trim((string) ($data['subject'] ?? $lesson['subject'])),
            'object_name' => trim((string) ($data['object_name'] ?? $lesson['object_name'])),
            'object_category' => trim((string) ($data['object_category'] ?? $lesson['object_category'])),
            'manufacturer' => trim((string) ($data['manufacturer'] ?? $lesson['manufacturer'] ?? '')),
            'model_number' => trim((string) ($data['model_number'] ?? $lesson['model_number'] ?? '')),
            'board_version' => trim((string) ($data['board_version'] ?? $lesson['board_version'] ?? '')),
            'variant_key' => trim((string) ($data['variant_key'] ?? $lesson['variant_key'] ?? '')),
            'semester' => array_key_exists('semester', $data) ? ($data['semester'] !== null ? (int) $data['semester'] : null) : ($lesson['semester'] !== null ? (int) $lesson['semester'] : null),
            'assignment_mode' => $data['assignment_mode'] ?? $lesson['assignment_mode'],
            'recognition_confidence' => (float) $lesson['recognition_confidence'],
            'recognition_provider' => $lesson['recognition_provider'],
            'recognition_status' => $data['recognition_status'] ?? $lesson['recognition_status'],
            'teacher_hint' => $data['teacher_hint'] ?? ($lesson['teacher_hint'] ?? ''),
            'candidates' => json_decode($lesson['candidates_json'] ?? '[]', true) ?: [],
            'candidate_assets' => json_decode($lesson['candidate_assets_json'] ?? '[]', true) ?: [],
            'reconstruction_mode' => $lesson['reconstruction_mode'],
            'is_approximation' => array_key_exists('is_approximation', $data) ? !empty($data['is_approximation']) : !empty($lesson['is_approximation']),
            'approximation_note' => $data['approximation_note'] ?? ($lesson['approximation_note'] ?? ''),
            'summary_explanation' => $data['summary_explanation'] ?? ($lesson['summary_explanation'] ?? ''),
            'working_principle' => $data['working_principle'] ?? ($lesson['working_principle'] ?? ''),
            'learning_objectives' => isset($data['learning_objectives']) && is_array($data['learning_objectives'])
                ? $data['learning_objectives']
                : (json_decode($lesson['learning_objectives_json'] ?? '[]', true) ?: []),
            'example_application' => $data['example_application'] ?? ($lesson['example_application'] ?? ''),
            'scene_spec' => $sceneSpec,
            'generation_log' => json_decode($lesson['generation_log_json'] ?? '[]', true) ?: [],
            'audit_status' => $lesson['audit_status'] ?? 'ok',
            'audit_notes' => $lesson['audit_notes'] ?? '',
            'attribution' => !empty($lesson['attribution_json']) ? json_decode($lesson['attribution_json'], true) : null,
        ]);

        if ($lesson['status'] === 'published' && (isset($data['semester']) || isset($data['student_ids']) || isset($data['assignment_mode']))) {
            $mode = ($data['assignment_mode'] ?? $lesson['assignment_mode']) === 'students' ? 'students' : 'semester';
            $sem = isset($data['semester']) ? (int) $data['semester'] : ($lesson['semester'] !== null ? (int) $lesson['semester'] : 1);
            $sIds = array_map('intval', is_array($data['student_ids'] ?? null) ? $data['student_ids'] : []);
            $model->publishAndAssign((int) $id, (int) $lesson['created_by_teacher_id'], $mode, $sem, $sIds);
        }

        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false, $sfTokenRow), '3D Learning lesson saved');
    }

    public static function publish($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $mode = ($data['assignment_mode'] ?? $lesson['assignment_mode'] ?? 'semester') === 'students' ? 'students' : 'semester';
        $semester = isset($data['semester']) && $data['semester'] !== '' ? (int) $data['semester'] : ($lesson['semester'] !== null ? (int) $lesson['semester'] : 1);
        $studentIds = array_values(array_filter(array_map('intval', is_array($data['student_ids'] ?? null) ? $data['student_ids'] : []), fn($x) => $x > 0));

        if ($mode === 'students' && empty($studentIds)) {
            Response::validationError(['student_ids' => 'Select at least one student when assigning to specific students.']);
        }
        if ($mode === 'semester' && ($semester < 0 || $semester > 8)) {
            Response::validationError(['semester' => 'Select a valid semester (1–8 or 0 for all semesters).']);
        }

        $model->publishAndAssign((int) $id, (int) $lesson['created_by_teacher_id'], $mode, $semester, $studentIds);

        $sfTokenRow = $model->getSketchfabToken((int) $decoded['user_id']) ?: null;
        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false, $sfTokenRow), '3D Learning lesson published and assigned');
    }

    public static function destroy($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        if ($model->deleteLesson((int) $id)) {
            Response::success(null, '3D Learning lesson deleted');
        } else {
            Response::error('Failed to delete 3D Learning lesson');
        }
    }

    public static function streamAsset($lessonId, $assetId): void
    {
        $decoded = self::requireAuth();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $lessonId);

        if (!$lesson) {
            Response::notFound('Asset not found');
        }

        if ($decoded['role'] === 'student') {
            $studentAuth = self::requireStudent();
            $assigned = $model->isStudentAssignedToLesson(
                (int) $lessonId,
                (int) $studentAuth['user_id'],
                (int) ($studentAuth['student']['semester'] ?? 0)
            );
            if (!$assigned) {
                Response::forbidden('Access denied to this 3D Learning asset');
            }
        } else {
            self::verifyTeacherCanManageLesson($decoded, $lesson);
        }

        $asset = $model->findAssetById((int) $lessonId, (int) $assetId);
        if (!$asset) {
            Response::notFound('Asset not found');
        }

        $binary = base64_decode((string) $asset['file_data']);
        if ($binary === false) {
            Response::error('Failed to decode asset');
        }

        if (ob_get_length()) {
            @ob_clean();
        }
        header('Content-Type: ' . $asset['mime_type']);
        header('Content-Length: ' . strlen($binary));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo $binary;
        exit();
    }

    public static function recordProgress($id): void
    {
        $studentAuth = self::requireStudent();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);

        if (!$lesson || ($lesson['status'] ?? '') !== 'published') {
            Response::notFound('3D Learning lesson not found');
        }

        $assigned = $model->isStudentAssignedToLesson(
            (int) $id,
            (int) $studentAuth['user_id'],
            (int) ($studentAuth['student']['semester'] ?? 0)
        );
        if (!$assigned) {
            Response::forbidden('You are not assigned to this 3D Learning lesson');
        }

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $progress = $model->upsertStudentProgress((int) $id, (int) $studentAuth['user_id'], $data);
        Response::success($progress, 'Progress updated');
    }

    public static function lessonProgressReport($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $rows = $model->getLessonProgressReportForTeacher((int) $id);
        Response::success($rows);
    }
}
