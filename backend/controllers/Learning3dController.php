<?php
/**
 * 3D Learning Controller
 *
 * Independent HTTP API controller for the 3D Learning module.
 * Enforces strict JWT auth, role separation, teacher ownership,
 * assigned-only student visibility, private asset streaming,
 * and end-to-end Photo -> Recognition -> 3D Scene -> Simulation orchestration.
 */

require_once __DIR__ . '/../models/Learning3d.php';
require_once __DIR__ . '/../models/Student.php';
require_once __DIR__ . '/../utils/Learning3dGenerator.php';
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

    private static function formatLessonForResponse(Learning3d $model, array $lesson, bool $isStudentViewer = false): array
    {
        $lessonId = (int) $lesson['id'];
        $assets = $model->getLessonAssetsMetadata($lessonId);
        $assignments = $isStudentViewer ? [] : $model->getAssignmentsForLesson($lessonId);

        return [
            'id' => $lessonId,
            'title' => $lesson['title'],
            'subject' => $lesson['subject'],
            'object_name' => $lesson['object_name'],
            'object_category' => $lesson['object_category'],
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
            'reconstruction_mode' => $lesson['reconstruction_mode'],
            'is_approximation' => !empty($lesson['is_approximation']),
            'approximation_note' => $lesson['approximation_note'] ?? '',
            'summary_explanation' => $lesson['summary_explanation'] ?? '',
            'working_principle' => $lesson['working_principle'] ?? '',
            'learning_objectives' => json_decode($lesson['learning_objectives_json'] ?? '[]', true) ?: [],
            'example_application' => $lesson['example_application'] ?? '',
            'scene_spec' => json_decode($lesson['scene_spec_json'] ?? '{}', true) ?: [],
            'generation_status' => $lesson['generation_status'] ?? 'succeeded',
            'generation_log' => $isStudentViewer ? [] : (json_decode($lesson['generation_log_json'] ?? '[]', true) ?: []),
            'generation_error' => $isStudentViewer ? null : ($lesson['generation_error'] ?? null),
            'provider_capabilities' => Learning3dGenerator::getProviderCapabilities(),
            'assets' => array_map(fn($a) => [
                'id' => (int) $a['id'],
                'asset_kind' => $a['asset_kind'],
                'view_label' => $a['view_label'],
                'original_name' => $a['original_name'],
                'mime_type' => $a['mime_type'],
                'file_size' => (int) $a['file_size'],
                'width' => $a['width'] !== null ? (int) $a['width'] : null,
                'height' => $a['height'] !== null ? (int) $a['height'] : null,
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
            Response::success([
                'lessons' => $model->getLessonsByTeacher((int) $decoded['user_id']),
                'capabilities' => Learning3dGenerator::getProviderCapabilities(),
            ]);
        }

        if ($decoded['role'] === 'admin') {
            Response::success([
                'lessons' => $model->getAllLessons(),
                'capabilities' => Learning3dGenerator::getProviderCapabilities(),
            ]);
        }

        Response::forbidden('Access denied');
    }

    // ---- Teacher Student Roster for Assignments ----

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

    // ---- Upload Photo(s) & Run Automatic Pipeline ----

    public static function generate(): void
    {
        $decoded = self::requireTeacherOrAdmin();

        // Collect uploaded photos from either photos[] or photo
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
            Response::validationError(['photos' => 'Please upload at least one JPG, PNG, or WebP photograph.']);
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

        $teacherHint = trim((string) ($_POST['hint'] ?? $_POST['teacher_hint'] ?? ''));
        $confirmedName = trim((string) ($_POST['confirmed_object_name'] ?? ''));
        $confirmedCategory = trim((string) ($_POST['confirmed_category'] ?? ''));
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

        // Create shell draft row first so assets obtain permanent lesson_id foreign keys
        $shellId = $model->createLesson([
            'title' => 'Generating 3D Lesson...',
            'subject' => 'STEM',
            'object_name' => $confirmedName ?: 'Analyzing Uploaded Object',
            'object_category' => 'general',
            'status' => 'draft',
            'semester' => $semester,
            'assignment_mode' => 'semester',
            'created_by_teacher_id' => (int) $decoded['user_id'],
            'recognition_confidence' => 0,
            'recognition_provider' => 'pending',
            'recognition_status' => 'needs_confirmation',
            'teacher_hint' => $teacherHint,
            'scene_spec' => [],
            'generation_status' => 'processing',
        ]);

        // Store validated images privately under learning3d_assets
        foreach ($validatedPhotos as &$p) {
            $p['dominant_colors'] = $visualAnalysis['dominant_colors'] ?? [];
            $assetId = $model->addAsset($shellId, array_merge($p, ['asset_kind' => 'source_photo']));
            $p['id'] = $assetId;
        }
        unset($p);

        // Execute multi-stage pipeline
        try {
            $generated = Learning3dGenerator::runPipeline($validatedPhotos, [
                'teacher_hint' => $teacherHint,
                'visual_analysis' => $visualAnalysis,
                'confirmed_object_name' => $confirmedName,
                'confirmed_category' => $confirmedCategory,
            ]);

            $model->updateLesson($shellId, array_merge($generated, [
                'semester' => $semester,
                'assignment_mode' => 'semester',
                'teacher_hint' => $teacherHint,
            ]));

            $lesson = $model->findLessonById($shellId);
            Response::success(self::formatLessonForResponse($model, $lesson, false), '3D Learning draft generated successfully', 201);
        } catch (\Throwable $e) {
            $model->deleteLesson($shellId);
            error_log('3D Learning generation error: ' . $e->getMessage());
            Response::error('Generation failed: ' . $e->getMessage(), 500);
        }
    }

    // ---- Confirm / Correct Object & Regenerate Scene ----

    public static function confirmAndRegenerate($id): void
    {
        $decoded = self::requireTeacherOrAdmin();
        $model = new Learning3d();
        $lesson = $model->findLessonById((int) $id);
        self::verifyTeacherCanManageLesson($decoded, $lesson);

        $data = json_decode(file_get_contents("php://input"), true) ?: [];
        $objectName = trim((string) ($data['object_name'] ?? ''));
        if ($objectName === '') {
            Response::validationError(['object_name' => 'Please enter the object name to confirm or correct identification.']);
        }
        $category = trim((string) ($data['object_category'] ?? ''));
        $hint = trim((string) ($data['teacher_hint'] ?? $lesson['teacher_hint'] ?? ''));

        $photos = $model->getLessonPhotoRecordsForPipeline((int) $id);
        $visualAnalysis = [];
        $assets = $model->getLessonAssetsMetadata((int) $id);
        if (!empty($assets[0]['dominant_colors_json'])) {
            $cols = json_decode($assets[0]['dominant_colors_json'], true);
            if (is_array($cols) && !empty($cols[0])) {
                $visualAnalysis['dominant_color'] = $cols[0];
                $visualAnalysis['accent_color'] = $cols[1] ?? $cols[0];
            }
        }

        $generated = Learning3dGenerator::runPipeline($photos, [
            'confirmed_object_name' => $objectName,
            'confirmed_category' => $category,
            'teacher_hint' => $hint,
            'visual_analysis' => $visualAnalysis,
        ]);

        // Preserve custom uploaded GLB attachment inside regenerated scene_spec if present
        foreach ($assets as $a) {
            if ($a['asset_kind'] === 'custom_model_glb') {
                $generated['scene_spec']['metadata']['custom_model_asset_id'] = (int) $a['id'];
                $generated['reconstruction_mode'] = 'custom_glb_with_educational_simulation';
            }
        }

        $model->updateLesson((int) $id, array_merge($generated, [
            'semester' => $lesson['semester'] !== null ? (int) $lesson['semester'] : 1,
            'assignment_mode' => $lesson['assignment_mode'] ?? 'semester',
            'teacher_hint' => $hint,
        ]));

        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false), '3D lesson regenerated for confirmed object');
    }

    // ---- Optional Manual .GLB / .GLTF Model Upload Fallback ----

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
        $assetId = $model->addAsset((int) $id, [
            'asset_kind' => 'custom_model_glb',
            'view_label' => 'custom_3d',
            'original_name' => $orig,
            'mime_type' => $mime,
            'file_size' => strlen($bytes),
            'raw_bytes' => $bytes,
            'width' => null,
            'height' => null,
        ]);

        $sceneSpec = json_decode($lesson['scene_spec_json'] ?? '{}', true) ?: [];
        if (!isset($sceneSpec['metadata'])) $sceneSpec['metadata'] = [];
        $sceneSpec['metadata']['custom_model_asset_id'] = $assetId;
        $model->updateLessonSceneOnly((int) $id, $sceneSpec);

        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false), 'Custom 3D model attached to lesson');
    }

    // ---- Show Single Lesson ----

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
            $payload = self::formatLessonForResponse($model, $lesson, true);
            $payload['student_progress'] = $model->getStudentProgress((int) $id, (int) $studentAuth['user_id']);
            Response::success($payload);
        }

        self::verifyTeacherCanManageLesson($decoded, $lesson);
        Response::success(self::formatLessonForResponse($model, $lesson, false));
    }

    // ---- Edit Draft / Lesson ----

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
            'semester' => array_key_exists('semester', $data) ? ($data['semester'] !== null ? (int) $data['semester'] : null) : ($lesson['semester'] !== null ? (int) $lesson['semester'] : null),
            'assignment_mode' => $data['assignment_mode'] ?? $lesson['assignment_mode'],
            'recognition_confidence' => (float) $lesson['recognition_confidence'],
            'recognition_provider' => $lesson['recognition_provider'],
            'recognition_status' => $data['recognition_status'] ?? $lesson['recognition_status'],
            'teacher_hint' => $data['teacher_hint'] ?? ($lesson['teacher_hint'] ?? ''),
            'candidates' => json_decode($lesson['candidates_json'] ?? '[]', true) ?: [],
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
        ]);

        // If already published and assignment params sent, sync assignments cleanly
        if ($lesson['status'] === 'published' && (isset($data['semester']) || isset($data['student_ids']) || isset($data['assignment_mode']))) {
            $mode = ($data['assignment_mode'] ?? $lesson['assignment_mode']) === 'students' ? 'students' : 'semester';
            $sem = isset($data['semester']) ? (int) $data['semester'] : ($lesson['semester'] !== null ? (int) $lesson['semester'] : 1);
            $sIds = array_map('intval', is_array($data['student_ids'] ?? null) ? $data['student_ids'] : []);
            $model->publishAndAssign((int) $id, (int) $lesson['created_by_teacher_id'], $mode, $sem, $sIds);
        }

        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false), '3D Learning lesson saved');
    }

    // ---- Publish & Assign ----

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

        $updated = $model->findLessonById((int) $id);
        Response::success(self::formatLessonForResponse($model, $updated, false), '3D Learning lesson published and assigned');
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

    // ---- Protected Private Asset Streaming (Photos & GLB Models) ----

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

    // ---- Module-Specific Student Progress Tracking ----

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
