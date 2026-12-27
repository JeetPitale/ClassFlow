<?php
/**
 * 3D Learning Model
 * Isolated database persistence for 3D lessons, private photo/model assets,
 * semester/student assignments, and module-specific learning progress.
 */

require_once __DIR__ . '/../config/database.php';

class Learning3d
{
    private $conn;
    private static $tablesEnsured = false;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->getConnection();
        $this->ensureTablesExist();
    }

    private function ensureTablesExist(): void
    {
        if (self::$tablesEnsured || !$this->conn) {
            return;
        }

        $statements = [
            "CREATE TABLE IF NOT EXISTS `learning3d_lessons` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `title` VARCHAR(255) NOT NULL,
              `subject` VARCHAR(120) NOT NULL DEFAULT 'STEM',
              `object_name` VARCHAR(255) NOT NULL,
              `object_category` VARCHAR(80) NOT NULL DEFAULT 'general',
              `status` VARCHAR(25) NOT NULL DEFAULT 'draft',
              `semester` INTEGER NULL DEFAULT NULL,
              `assignment_mode` VARCHAR(30) NOT NULL DEFAULT 'semester',
              `created_by_teacher_id` INTEGER NOT NULL,
              `recognition_confidence` REAL NOT NULL DEFAULT 0,
              `recognition_provider` VARCHAR(80) NOT NULL DEFAULT 'multimodal_pipeline',
              `recognition_status` VARCHAR(35) NOT NULL DEFAULT 'confirmed',
              `teacher_hint` TEXT DEFAULT '',
              `candidates_json` TEXT DEFAULT NULL,
              `reconstruction_mode` VARCHAR(60) NOT NULL DEFAULT 'procedural_blueprint',
              `is_approximation` BOOLEAN NOT NULL DEFAULT 1,
              `approximation_note` TEXT DEFAULT '',
              `summary_explanation` TEXT DEFAULT '',
              `working_principle` TEXT DEFAULT '',
              `learning_objectives_json` TEXT DEFAULT '[]',
              `example_application` TEXT DEFAULT '',
              `scene_spec_json` LONGTEXT NOT NULL,
              `generation_status` VARCHAR(30) NOT NULL DEFAULT 'succeeded',
              `generation_log_json` TEXT DEFAULT '[]',
              `generation_error` TEXT DEFAULT NULL,
              `published_at` TIMESTAMP NULL DEFAULT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE IF NOT EXISTS `learning3d_assets` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `lesson_id` INTEGER NOT NULL,
              `asset_kind` VARCHAR(30) NOT NULL DEFAULT 'source_photo',
              `view_label` VARCHAR(60) DEFAULT 'primary',
              `original_name` VARCHAR(255) NOT NULL,
              `mime_type` VARCHAR(100) NOT NULL,
              `file_size` INTEGER NOT NULL,
              `file_data` LONGTEXT NOT NULL,
              `width` INTEGER NULL DEFAULT NULL,
              `height` INTEGER NULL DEFAULT NULL,
              `dominant_colors_json` TEXT DEFAULT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`lesson_id`) REFERENCES `learning3d_lessons`(`id`) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS `learning3d_assignments` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `lesson_id` INTEGER NOT NULL,
              `semester` INTEGER NULL DEFAULT NULL,
              `student_id` INTEGER NULL DEFAULT NULL,
              `assigned_by_teacher_id` INTEGER NOT NULL,
              `due_at` TIMESTAMP NULL DEFAULT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`lesson_id`) REFERENCES `learning3d_lessons`(`id`) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS `learning3d_progress` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `lesson_id` INTEGER NOT NULL,
              `student_id` INTEGER NOT NULL,
              `explore_count` INTEGER NOT NULL DEFAULT 0,
              `hotspots_viewed_json` TEXT DEFAULT '[]',
              `simulation_plays` INTEGER NOT NULL DEFAULT 0,
              `parameter_changes` INTEGER NOT NULL DEFAULT 0,
              `last_mode` VARCHAR(20) DEFAULT 'explore',
              `status` VARCHAR(25) NOT NULL DEFAULT 'not_started',
              `time_spent_seconds` INTEGER NOT NULL DEFAULT 0,
              `last_interaction_at` TIMESTAMP NULL DEFAULT NULL,
              `completed_at` TIMESTAMP NULL DEFAULT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              UNIQUE (`lesson_id`, `student_id`),
              FOREIGN KEY (`lesson_id`) REFERENCES `learning3d_lessons`(`id`) ON DELETE CASCADE
            )",
        ];

        foreach ($statements as $sql) {
            $this->conn->exec($sql);
        }
        self::$tablesEnsured = true;
    }

    public function createLesson(array $data): int
    {
        $query = "INSERT INTO learning3d_lessons
                  (title, subject, object_name, object_category, status, semester, assignment_mode,
                   created_by_teacher_id, recognition_confidence, recognition_provider, recognition_status,
                   teacher_hint, candidates_json, reconstruction_mode, is_approximation, approximation_note,
                   summary_explanation, working_principle, learning_objectives_json, example_application,
                   scene_spec_json, generation_status, generation_log_json, generation_error)
                  VALUES
                  (:title, :subject, :object_name, :object_category, :status, :semester, :assignment_mode,
                   :teacher_id, :conf, :provider, :rec_status,
                   :teacher_hint, :candidates_json, :recon_mode, :is_approx, :approx_note,
                   :summary_explanation, :working_principle, :objectives_json, :example_app,
                   :scene_spec_json, :gen_status, :gen_log_json, :gen_error)";

        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':title', (string) $data['title']);
        $stmt->bindValue(':subject', (string) ($data['subject'] ?? 'STEM'));
        $stmt->bindValue(':object_name', (string) $data['object_name']);
        $stmt->bindValue(':object_category', (string) ($data['object_category'] ?? 'general'));
        $stmt->bindValue(':status', (string) ($data['status'] ?? 'draft'));
        $stmt->bindValue(':semester', $data['semester'] !== null ? (int) $data['semester'] : null);
        $stmt->bindValue(':assignment_mode', (string) ($data['assignment_mode'] ?? 'semester'));
        $stmt->bindValue(':teacher_id', (int) $data['created_by_teacher_id']);
        $stmt->bindValue(':conf', (float) ($data['recognition_confidence'] ?? 0));
        $stmt->bindValue(':provider', (string) ($data['recognition_provider'] ?? 'local'));
        $stmt->bindValue(':rec_status', (string) ($data['recognition_status'] ?? 'confirmed'));
        $stmt->bindValue(':teacher_hint', (string) ($data['teacher_hint'] ?? ''));
        $stmt->bindValue(':candidates_json', json_encode($data['candidates'] ?? []));
        $stmt->bindValue(':recon_mode', (string) ($data['reconstruction_mode'] ?? 'procedural_blueprint'));
        $stmt->bindValue(':is_approx', !empty($data['is_approximation']) ? 1 : 0);
        $stmt->bindValue(':approx_note', (string) ($data['approximation_note'] ?? ''));
        $stmt->bindValue(':summary_explanation', (string) ($data['summary_explanation'] ?? ''));
        $stmt->bindValue(':working_principle', (string) ($data['working_principle'] ?? ''));
        $stmt->bindValue(':objectives_json', json_encode($data['learning_objectives'] ?? []));
        $stmt->bindValue(':example_app', (string) ($data['example_application'] ?? ''));
        $stmt->bindValue(':scene_spec_json', json_encode($data['scene_spec'] ?? []));
        $stmt->bindValue(':gen_status', (string) ($data['generation_status'] ?? 'succeeded'));
        $stmt->bindValue(':gen_log_json', json_encode($data['generation_log'] ?? []));
        $stmt->bindValue(':gen_error', $data['generation_error'] ?? null);

        $stmt->execute();
        return (int) $this->conn->lastInsertId();
    }

    public function updateLesson(int $id, array $data): bool
    {
        $query = "UPDATE learning3d_lessons
                  SET title = :title,
                      subject = :subject,
                      object_name = :object_name,
                      object_category = :object_category,
                      semester = :semester,
                      assignment_mode = :assignment_mode,
                      recognition_confidence = :conf,
                      recognition_provider = :provider,
                      recognition_status = :rec_status,
                      teacher_hint = :teacher_hint,
                      candidates_json = :candidates_json,
                      reconstruction_mode = :recon_mode,
                      is_approximation = :is_approx,
                      approximation_note = :approx_note,
                      summary_explanation = :summary_explanation,
                      working_principle = :working_principle,
                      learning_objectives_json = :objectives_json,
                      example_application = :example_app,
                      scene_spec_json = :scene_spec_json,
                      generation_log_json = :gen_log_json,
                      updated_at = CURRENT_TIMESTAMP
                  WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':title', (string) $data['title']);
        $stmt->bindValue(':subject', (string) ($data['subject'] ?? 'STEM'));
        $stmt->bindValue(':object_name', (string) $data['object_name']);
        $stmt->bindValue(':object_category', (string) ($data['object_category'] ?? 'general'));
        $stmt->bindValue(':semester', $data['semester'] !== null ? (int) $data['semester'] : null);
        $stmt->bindValue(':assignment_mode', (string) ($data['assignment_mode'] ?? 'semester'));
        $stmt->bindValue(':conf', (float) ($data['recognition_confidence'] ?? 0));
        $stmt->bindValue(':provider', (string) ($data['recognition_provider'] ?? 'local'));
        $stmt->bindValue(':rec_status', (string) ($data['recognition_status'] ?? 'confirmed'));
        $stmt->bindValue(':teacher_hint', (string) ($data['teacher_hint'] ?? ''));
        $stmt->bindValue(':candidates_json', json_encode($data['candidates'] ?? []));
        $stmt->bindValue(':recon_mode', (string) ($data['reconstruction_mode'] ?? 'procedural_blueprint'));
        $stmt->bindValue(':is_approx', !empty($data['is_approximation']) ? 1 : 0);
        $stmt->bindValue(':approx_note', (string) ($data['approximation_note'] ?? ''));
        $stmt->bindValue(':summary_explanation', (string) ($data['summary_explanation'] ?? ''));
        $stmt->bindValue(':working_principle', (string) ($data['working_principle'] ?? ''));
        $stmt->bindValue(':objectives_json', json_encode($data['learning_objectives'] ?? []));
        $stmt->bindValue(':example_app', (string) ($data['example_application'] ?? ''));
        $stmt->bindValue(':scene_spec_json', is_string($data['scene_spec']) ? $data['scene_spec'] : json_encode($data['scene_spec'] ?? []));
        $stmt->bindValue(':gen_log_json', is_string($data['generation_log']) ? $data['generation_log'] : json_encode($data['generation_log'] ?? []));
        $stmt->bindValue(':id', $id);

        return $stmt->execute();
    }

    public function updateLessonSceneOnly(int $id, array $sceneSpec): bool
    {
        $stmt = $this->conn->prepare("UPDATE learning3d_lessons SET scene_spec_json = :spec, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->bindValue(':spec', json_encode($sceneSpec));
        $stmt->bindValue(':id', $id);
        return $stmt->execute();
    }

    public function publishAndAssign(int $lessonId, int $teacherId, string $assignmentMode, ?int $semester, array $studentIds): bool
    {
        $del = $this->conn->prepare("DELETE FROM learning3d_assignments WHERE lesson_id = :lid");
        $del->bindValue(':lid', $lessonId);
        $del->execute();

        if ($assignmentMode === 'students' && !empty($studentIds)) {
            foreach ($studentIds as $sid) {
                $ins = $this->conn->prepare(
                    "INSERT INTO learning3d_assignments (lesson_id, semester, student_id, assigned_by_teacher_id)
                     VALUES (:lid, NULL, :sid, :tid)"
                );
                $ins->bindValue(':lid', $lessonId);
                $ins->bindValue(':sid', (int) $sid);
                $ins->bindValue(':tid', $teacherId);
                $ins->execute();
            }
        } else {
            $ins = $this->conn->prepare(
                "INSERT INTO learning3d_assignments (lesson_id, semester, student_id, assigned_by_teacher_id)
                 VALUES (:lid, :sem, NULL, :tid)"
            );
            $ins->bindValue(':lid', $lessonId);
            $ins->bindValue(':sem', $semester !== null ? (int) $semester : 0);
            $ins->bindValue(':tid', $teacherId);
            $ins->execute();
        }

        $upd = $this->conn->prepare(
            "UPDATE learning3d_lessons
             SET status = 'published',
                 assignment_mode = :mode,
                 semester = :sem,
                 published_at = COALESCE(published_at, CURRENT_TIMESTAMP),
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :lid"
        );
        $upd->bindValue(':mode', $assignmentMode);
        $upd->bindValue(':sem', $semester !== null ? (int) $semester : null);
        $upd->bindValue(':lid', $lessonId);
        return $upd->execute();
    }

    public function findLessonById(int $id)
    {
        $query = "SELECT l.*, t.name as teacher_name
                  FROM learning3d_lessons l
                  LEFT JOIN teachers t ON l.created_by_teacher_id = t.id
                  WHERE l.id = :id LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':id', $id);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function deleteLesson(int $id): bool
    {
        $s1 = $this->conn->prepare("DELETE FROM learning3d_progress WHERE lesson_id = :lid1");
        $s1->bindValue(':lid1', $id);
        $s1->execute();

        $s2 = $this->conn->prepare("DELETE FROM learning3d_assignments WHERE lesson_id = :lid2");
        $s2->bindValue(':lid2', $id);
        $s2->execute();

        $s3 = $this->conn->prepare("DELETE FROM learning3d_assets WHERE lesson_id = :lid3");
        $s3->bindValue(':lid3', $id);
        $s3->execute();

        $s4 = $this->conn->prepare("DELETE FROM learning3d_lessons WHERE id = :lid4");
        $s4->bindValue(':lid4', $id);
        return $s4->execute();
    }

    public function addAsset(int $lessonId, array $asset): int
    {
        $query = "INSERT INTO learning3d_assets
                  (lesson_id, asset_kind, view_label, original_name, mime_type, file_size, file_data, width, height, dominant_colors_json)
                  VALUES
                  (:lid, :kind, :view_label, :orig, :mime, :size, :data, :w, :h, :colors)";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':lid', $lessonId);
        $stmt->bindValue(':kind', (string) ($asset['asset_kind'] ?? 'source_photo'));
        $stmt->bindValue(':view_label', (string) ($asset['view_label'] ?? 'primary'));
        $stmt->bindValue(':orig', (string) $asset['original_name']);
        $stmt->bindValue(':mime', (string) $asset['mime_type']);
        $stmt->bindValue(':size', (int) $asset['file_size']);
        $stmt->bindValue(':data', base64_encode($asset['raw_bytes']));
        $stmt->bindValue(':w', $asset['width'] !== null ? (int) $asset['width'] : null);
        $stmt->bindValue(':h', $asset['height'] !== null ? (int) $asset['height'] : null);
        $stmt->bindValue(':colors', json_encode($asset['dominant_colors'] ?? []));
        $stmt->execute();
        return (int) $this->conn->lastInsertId();
    }

    public function getLessonAssetsMetadata(int $lessonId): array
    {
        $query = "SELECT id, lesson_id, asset_kind, view_label, original_name, mime_type, file_size, width, height, dominant_colors_json, created_at
                  FROM learning3d_assets
                  WHERE lesson_id = :lid
                  ORDER BY id ASC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':lid', $lessonId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getLessonPhotoRecordsForPipeline(int $lessonId): array
    {
        $query = "SELECT id, original_name, mime_type, file_size, file_data, width, height
                  FROM learning3d_assets
                  WHERE lesson_id = :lid AND asset_kind = 'source_photo'
                  ORDER BY id ASC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':lid', $lessonId);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(function ($r) {
            return [
                'id' => (int) $r['id'],
                'original_name' => $r['original_name'],
                'mime_type' => $r['mime_type'],
                'width' => $r['width'] !== null ? (int) $r['width'] : null,
                'height' => $r['height'] !== null ? (int) $r['height'] : null,
                'raw_bytes' => base64_decode((string) $r['file_data']) ?: '',
            ];
        }, $rows);
    }

    public function findAssetById(int $lessonId, int $assetId)
    {
        $query = "SELECT * FROM learning3d_assets WHERE lesson_id = :lid AND id = :aid LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':lid', $lessonId);
        $stmt->bindValue(':aid', $assetId);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function getAssignmentsForLesson(int $lessonId): array
    {
        $query = "SELECT a.*, s.name as student_name, s.email as student_email, s.semester as student_semester
                  FROM learning3d_assignments a
                  LEFT JOIN students s ON a.student_id = s.id
                  WHERE a.lesson_id = :lid
                  ORDER BY a.id ASC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':lid', $lessonId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getLessonsByTeacher(int $teacherId): array
    {
        $query = "SELECT l.id, l.title, l.subject, l.object_name, l.object_category, l.status,
                  l.semester, l.assignment_mode, l.created_by_teacher_id, l.recognition_confidence,
                  l.recognition_provider, l.recognition_status, l.reconstruction_mode, l.is_approximation,
                  l.published_at, l.created_at, l.updated_at,
                  (SELECT COUNT(*) FROM learning3d_assets a WHERE a.lesson_id = l.id AND a.asset_kind = 'source_photo') as photo_count,
                  (SELECT COUNT(*) FROM learning3d_progress p WHERE p.lesson_id = l.id) as student_engagement_count,
                  (SELECT COUNT(*) FROM learning3d_progress p2 WHERE p2.lesson_id = l.id AND p2.status = 'completed') as completed_count
                  FROM learning3d_lessons l
                  WHERE l.created_by_teacher_id = :tid
                  ORDER BY l.updated_at DESC, l.id DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':tid', $teacherId);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getAllLessons(): array
    {
        $query = "SELECT l.id, l.title, l.subject, l.object_name, l.object_category, l.status,
                  l.semester, l.assignment_mode, l.created_by_teacher_id, l.recognition_confidence,
                  l.recognition_provider, l.recognition_status, l.reconstruction_mode, l.is_approximation,
                  l.published_at, l.created_at, l.updated_at, t.name as teacher_name,
                  (SELECT COUNT(*) FROM learning3d_assets a WHERE a.lesson_id = l.id AND a.asset_kind = 'source_photo') as photo_count,
                  (SELECT COUNT(*) FROM learning3d_progress p WHERE p.lesson_id = l.id) as student_engagement_count,
                  (SELECT COUNT(*) FROM learning3d_progress p2 WHERE p2.lesson_id = l.id AND p2.status = 'completed') as completed_count
                  FROM learning3d_lessons l
                  LEFT JOIN teachers t ON l.created_by_teacher_id = t.id
                  ORDER BY l.updated_at DESC, l.id DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getAssignedPublishedLessonsForStudent(int $studentId, int $studentSemester): array
    {
        $query = "SELECT DISTINCT l.id, l.title, l.subject, l.object_name, l.object_category,
                  l.semester, l.assignment_mode, l.recognition_confidence, l.reconstruction_mode,
                  l.is_approximation, l.approximation_note, l.summary_explanation, l.published_at, l.created_at,
                  t.name as teacher_name,
                  p.status as progress_status, p.explore_count, p.simulation_plays,
                  p.hotspots_viewed_json, p.time_spent_seconds, p.completed_at
                  FROM learning3d_lessons l
                  JOIN learning3d_assignments a ON a.lesson_id = l.id
                  LEFT JOIN teachers t ON l.created_by_teacher_id = t.id
                  LEFT JOIN learning3d_progress p ON p.lesson_id = l.id AND p.student_id = :sid_prog
                  WHERE l.status = 'published'
                    AND (a.student_id = :sid_assign OR a.semester = :sem_assign OR a.semester = 0)
                  ORDER BY l.published_at DESC, l.id DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':sid_prog', $studentId);
        $stmt->bindValue(':sid_assign', $studentId);
        $stmt->bindValue(':sem_assign', $studentSemester);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function isStudentAssignedToLesson(int $lessonId, int $studentId, int $studentSemester): bool
    {
        $query = "SELECT a.id
                  FROM learning3d_assignments a
                  JOIN learning3d_lessons l ON l.id = a.lesson_id
                  WHERE a.lesson_id = :lid
                    AND l.status = 'published'
                    AND (a.student_id = :sid OR a.semester = :sem OR a.semester = 0)
                  LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':lid', $lessonId);
        $stmt->bindValue(':sid', $studentId);
        $stmt->bindValue(':sem', $studentSemester);
        $stmt->execute();
        return (bool) $stmt->fetch();
    }

    public function getStudentProgress(int $lessonId, int $studentId)
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM learning3d_progress WHERE lesson_id = :lid AND student_id = :sid LIMIT 1"
        );
        $stmt->bindValue(':lid', $lessonId);
        $stmt->bindValue(':sid', $studentId);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function upsertStudentProgress(int $lessonId, int $studentId, array $event): array
    {
        $existing = $this->getStudentProgress($lessonId, $studentId);
        $hotspotsViewed = [];
        if ($existing && !empty($existing['hotspots_viewed_json'])) {
            $decoded = json_decode($existing['hotspots_viewed_json'], true);
            if (is_array($decoded)) {
                $hotspotsViewed = $decoded;
            }
        }
        if (!empty($event['hotspot_id']) && !in_array((string) $event['hotspot_id'], $hotspotsViewed, true)) {
            $hotspotsViewed[] = (string) $event['hotspot_id'];
        }

        $exploreCount = (int) ($existing['explore_count'] ?? 0) + (!empty($event['explored']) ? 1 : 0);
        $simPlays = (int) ($existing['simulation_plays'] ?? 0) + (!empty($event['played_simulation']) ? 1 : 0);
        $paramChanges = (int) ($existing['parameter_changes'] ?? 0) + (!empty($event['changed_parameter']) ? 1 : 0);
        $timeAdd = max(0, min(600, (int) ($event['add_seconds'] ?? 0)));
        $totalTime = (int) ($existing['time_spent_seconds'] ?? 0) + $timeAdd;
        $lastMode = in_array($event['mode'] ?? '', ['explore', 'play'], true) ? $event['mode'] : ($existing['last_mode'] ?? 'explore');

        $markComplete = !empty($event['mark_completed']) || ($simPlays >= 1 && count($hotspotsViewed) >= 1);
        $status = $markComplete ? 'completed' : 'in_progress';
        if ($existing && $existing['status'] === 'completed') {
            $status = 'completed';
        }

        if ($existing) {
            $stmt = $this->conn->prepare(
                "UPDATE learning3d_progress
                 SET explore_count = :exp,
                     hotspots_viewed_json = :hsv,
                     simulation_plays = :sp,
                     parameter_changes = :pc,
                     last_mode = :lm,
                     status = :st,
                     time_spent_seconds = :ts,
                     last_interaction_at = CURRENT_TIMESTAMP,
                     completed_at = CASE WHEN :mark_done = 1 AND completed_at IS NULL THEN CURRENT_TIMESTAMP ELSE completed_at END,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE lesson_id = :lid AND student_id = :sid"
            );
            $stmt->bindValue(':exp', $exploreCount);
            $stmt->bindValue(':hsv', json_encode($hotspotsViewed));
            $stmt->bindValue(':sp', $simPlays);
            $stmt->bindValue(':pc', $paramChanges);
            $stmt->bindValue(':lm', $lastMode);
            $stmt->bindValue(':st', $status);
            $stmt->bindValue(':ts', $totalTime);
            $stmt->bindValue(':mark_done', $status === 'completed' ? 1 : 0);
            $stmt->bindValue(':lid', $lessonId);
            $stmt->bindValue(':sid', $studentId);
            $stmt->execute();
        } else {
            $stmt = $this->conn->prepare(
                "INSERT INTO learning3d_progress
                 (lesson_id, student_id, explore_count, hotspots_viewed_json, simulation_plays, parameter_changes,
                  last_mode, status, time_spent_seconds, last_interaction_at, completed_at)
                 VALUES
                 (:lid, :sid, :exp, :hsv, :sp, :pc, :lm, :st, :ts, CURRENT_TIMESTAMP,
                  CASE WHEN :mark_done = 1 THEN CURRENT_TIMESTAMP ELSE NULL END)"
            );
            $stmt->bindValue(':lid', $lessonId);
            $stmt->bindValue(':sid', $studentId);
            $stmt->bindValue(':exp', $exploreCount);
            $stmt->bindValue(':hsv', json_encode($hotspotsViewed));
            $stmt->bindValue(':sp', $simPlays);
            $stmt->bindValue(':pc', $paramChanges);
            $stmt->bindValue(':lm', $lastMode);
            $stmt->bindValue(':st', $status);
            $stmt->bindValue(':ts', $totalTime);
            $stmt->bindValue(':mark_done', $status === 'completed' ? 1 : 0);
            $stmt->execute();
        }

        return $this->getStudentProgress($lessonId, $studentId) ?: [];
    }

    public function getLessonProgressReportForTeacher(int $lessonId): array
    {
        $assignments = $this->getAssignmentsForLesson($lessonId);
        if (empty($assignments)) {
            return [];
        }

        $query = "SELECT s.id as student_id, s.name, s.email, s.enrollment_no, s.semester,
                  COALESCE(p.status, 'not_started') as status,
                  COALESCE(p.explore_count, 0) as explore_count,
                  COALESCE(p.simulation_plays, 0) as simulation_plays,
                  COALESCE(p.parameter_changes, 0) as parameter_changes,
                  COALESCE(p.hotspots_viewed_json, '[]') as hotspots_viewed_json,
                  COALESCE(p.time_spent_seconds, 0) as time_spent_seconds,
                  p.last_interaction_at, p.completed_at
                  FROM students s
                  LEFT JOIN learning3d_progress p ON p.student_id = s.id AND p.lesson_id = :lid_p
                  WHERE EXISTS (
                    SELECT 1 FROM learning3d_assignments a
                    WHERE a.lesson_id = :lid_a
                      AND (a.student_id = s.id OR a.semester = s.semester OR a.semester = 0)
                  )
                  ORDER BY s.semester ASC, s.name ASC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':lid_p', $lessonId);
        $stmt->bindValue(':lid_a', $lessonId);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
