<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$course_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// 1. Курс туралы ақпаратты алу
$stmt = $pdo->prepare("SELECT * FROM courses WHERE id = ?");
$stmt->execute([$course_id]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    die("Курс табылмады! <a href='courses.php'>Курстарға оралу</a>");
}

// 2. Қолданушы осы курсқа жазылғанын тексеру
$checkEnroll = $pdo->prepare("SELECT * FROM enrollments WHERE user_id = ? AND course_id = ?");
$checkEnroll->execute([$user_id, $course_id]);
if (!$checkEnroll->fetch()) {
    header("Location: courses.php");
    exit();
}

// 3. Курс тапсырмасын тапсыру / жаңарту
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_assignment'])) {
    $assignment_id = (int)($_POST['assignment_id'] ?? 0);
    $answer_note = trim($_POST['answer_note'] ?? '');

    // Тапсырма расымен осы курсқа тиесілі екенін тексеру
    $chkAssign = $pdo->prepare("SELECT id FROM course_assignments WHERE id = ? AND course_id = ?");
    $chkAssign->execute([$assignment_id, $course_id]);

    if ($chkAssign->fetch()) {
        $subSql = "INSERT INTO assignment_submissions (assignment_id, user_id, answer_note, status, submitted_at)
                   VALUES (?, ?, ?, 'submitted', NOW())
                   ON DUPLICATE KEY UPDATE
                       answer_note = VALUES(answer_note),
                       status = 'submitted',
                       submitted_at = NOW()";
        $subStmt = $pdo->prepare($subSql);
        $subStmt->execute([$assignment_id, $user_id, $answer_note]);
    }

    $lessonParam = isset($_GET['lesson']) ? '&lesson=' . (int)$_GET['lesson'] : '';
    header("Location: course_view.php?id=" . $course_id . $lessonParam);
    exit();
}

// 4. Осы курсқа тиесілі сабақтарды алу
$lessonStmt = $pdo->prepare("SELECT * FROM lessons WHERE course_id = ? ORDER BY order_num ASC");
$lessonStmt->execute([$course_id]);
$lessons = $lessonStmt->fetchAll(PDO::FETCH_ASSOC);

$active_lesson_id = isset($_GET['lesson']) ? (int)$_GET['lesson'] : ($lessons[0]['id'] ?? 0);
$current_lesson = null;
foreach ($lessons as $l) {
    if ((int)$l['id'] === $active_lesson_id) {
        $current_lesson = $l;
        break;
    }
}

// 5. Курстың дайын тапсырмалары мен студенттің орындау күйі
$assignStmt = $pdo->prepare("
    SELECT ca.*, s.status AS sub_status, s.answer_note, s.submitted_at
    FROM course_assignments ca
    LEFT JOIN assignment_submissions s
        ON ca.id = s.assignment_id AND s.user_id = ?
    WHERE ca.course_id = ?
    ORDER BY ca.id ASC
");
$assignStmt->execute([$user_id, $course_id]);
$assignments = $assignStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <title>UniHelper - <?= htmlspecialchars($course['title']) ?></title>
    <link rel="stylesheet" href="style.css">
    <style>
        .course-layout { max-width: 1100px; margin: 30px auto; padding: 0 20px; display: grid; grid-template-columns: 320px 1fr; gap: 25px; }
        .sidebar { background: white; padding: 20px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.06); height: fit-content; }
        .sidebar h3 { color: #1a237e; margin-bottom: 15px; font-size: 18px; border-bottom: 2px solid #e8eaf6; padding-bottom: 10px; }
        .lesson-list { list-style: none; padding: 0; margin: 0; }
        .lesson-item { margin-bottom: 8px; }
        .lesson-link { display: block; padding: 12px 15px; border-radius: 8px; text-decoration: none; color: #333; background: #f8f9fa; transition: 0.2s; font-size: 14px; border-left: 4px solid transparent; }
        .lesson-link:hover { background: #e8eaf6; }
        .lesson-link.active { background: #e8eaf6; color: #1a237e; font-weight: bold; border-left-color: #1a237e; }
        .content-box { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
        .course-header { background: linear-gradient(135deg, #1a237e, #3949ab); color: white; padding: 25px; border-radius: 10px; margin-bottom: 25px; }
        .lesson-body { line-height: 1.8; color: #2c3e50; font-size: 16px; margin-top: 20px; }
        .back-btn { display: inline-block; margin-bottom: 15px; color: #1a237e; text-decoration: none; font-weight: bold; }
        .assignments-section { margin-top: 35px; padding-top: 25px; border-top: 2px solid #e8eaf6; }
        .assignment-card { border: 1px solid #e0e4f0; border-radius: 10px; padding: 18px; margin-bottom: 16px; background: #fafbff; }
        .assignment-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; }
        .badge-submitted { background: #e8f5e9; color: #2e7d32; padding: 5px 12px; border-radius: 20px; font-size: 13px; font-weight: bold; }
        .badge-pending { background: #fff3e0; color: #ef6c00; padding: 5px 12px; border-radius: 20px; font-size: 13px; font-weight: bold; }
        .deadline-text { font-size: 13px; color: #666; margin-top: 6px; }
        .submit-form { margin-top: 14px; display: grid; gap: 10px; }
        .submit-form textarea { width: 100%; padding: 10px; border: 1px solid #cfd8dc; border-radius: 6px; font-family: inherit; box-sizing: border-box; }
        .btn-submit-task { background: #1a237e; color: white; border: none; padding: 9px 18px; border-radius: 6px; cursor: pointer; font-weight: bold; width: fit-content; }
        .btn-submit-task:hover { background: #283593; }
        .saved-note { margin-top: 10px; font-size: 13px; color: #37474f; background: #eef2f7; padding: 8px 12px; border-radius: 6px; }
        @media (max-width: 768px) { .course-layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="logo">UniHelper</div>
        <nav>
            <a href="dashboard.php">Жеке кабинет</a>
            <a href="tasks.php">Тапсырмалар</a>
            <a href="courses.php" class="active">Курстар</a>
            <a href="profile.php">Профиль</a>
            <a href="logout.php" style="color: #ff8a80;">Шығу</a>
        </nav>
    </header>

    <main>
        <div style="max-width: 1100px; margin: 20px auto 0; padding: 0 20px;">
            <a href="courses.php" class="back-btn">← Барлық курстарға оралу</a>
            <div class="course-header">
                <h1><?= htmlspecialchars($course['title']) ?></h1>
                <p style="margin-top: 8px; opacity: 0.9;"><?= htmlspecialchars($course['description']) ?></p>
            </div>
        </div>

        <div class="course-layout">
            <aside class="sidebar">
                <h3>📚 Сабақтар бағдарламасы</h3>
                <?php if (count($lessons) > 0): ?>
                    <ul class="lesson-list">
                        <?php foreach ($lessons as $lesson): ?>
                            <li class="lesson-item">
                                <a href="course_view.php?id=<?= $course_id ?>&lesson=<?= (int)$lesson['id'] ?>"
                                   class="lesson-link <?= ($current_lesson && (int)$current_lesson['id'] === (int)$lesson['id']) ? 'active' : '' ?>">
                                    <?= htmlspecialchars($lesson['title']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p style="color: #777; font-size: 14px;">Бұл курсқа әлі сабақтар қосылмаған.</p>
                <?php endif; ?>
            </aside>

            <section class="content-box">
                <?php if ($current_lesson): ?>
                    <h2 style="color: #1a237e; border-bottom: 1px solid #eee; padding-bottom: 15px;">
                        <?= htmlspecialchars($current_lesson['title']) ?>
                    </h2>
                    <div class="lesson-body">
                        <p><?= nl2br(htmlspecialchars($current_lesson['content'])) ?></p>
                    </div>
                <?php else: ?>
                    <p>Оқу үшін сол жақтан сабақты таңдаңыз.</p>
                <?php endif; ?>

                <div class="assignments-section">
                    <h3 style="color: #1a237e; margin-bottom: 15px;">📌 Курс тапсырмалары</h3>

                    <?php if (count($assignments) > 0): ?>
                        <?php foreach ($assignments as $a): ?>
                            <?php $isSubmitted = (($a['sub_status'] ?? '') === 'submitted'); ?>
                            <div class="assignment-card">
                                <div class="assignment-top">
                                    <div>
                                        <h4 style="margin: 0; color: #1a237e; font-size: 16px;">
                                            <?= htmlspecialchars($a['title']) ?>
                                        </h4>
                                        <p style="margin: 6px 0 0; color: #333; font-size: 14px;">
                                            <?= nl2br(htmlspecialchars($a['description'])) ?>
                                        </p>
                                        <?php if (!empty($a['deadline'])): ?>
                                            <div class="deadline-text">📅 Тапсыру мерзімі: <?= htmlspecialchars($a['deadline']) ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($isSubmitted): ?>
                                        <span class="badge-submitted">✓ Тапсырылды</span>
                                    <?php else: ?>
                                        <span class="badge-pending">Тапсырылмаған</span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($a['answer_note'])): ?>
                                    <div class="saved-note">
                                        <strong>Жіберілген жауап / сілтеме:</strong> <?= htmlspecialchars($a['answer_note']) ?>
                                        <?php if (!empty($a['submitted_at'])): ?>
                                            <span style="color: #78909c;"> (<?= htmlspecialchars($a['submitted_at']) ?>)</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <form method="POST" action="course_view.php?id=<?= $course_id ?><?= $active_lesson_id ? '&lesson=' . $active_lesson_id : '' ?>" class="submit-form">
                                    <input type="hidden" name="assignment_id" value="<?= (int)$a['id'] ?>">
                                    <textarea name="answer_note" rows="2" placeholder="Жауап сілтемесін немесе қысқаша түсіндірмені жазыңыз..."><?= htmlspecialchars($a['answer_note'] ?? '') ?></textarea>
                                    <button type="submit" name="submit_assignment" class="btn-submit-task">
                                        <?= $isSubmitted ? 'Жауапты жаңарту' : 'Тапсырманы тапсыру' ?>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="color: #777; font-size: 14px;">Бұл курсқа әлі тапсырмалар тіркелмеген.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>

    <footer>
        <p>&copy; 2026 UniHelper. Барлық құқықтар қорғалған.</p>
    </footer>
</body>
</html>