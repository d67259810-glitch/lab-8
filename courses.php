<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Курсқа жазылу немесе бас тарту логикасы
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['course_id'])) {
    $course_id = (int)$_POST['course_id'];
    $action = $_POST['action'];

    if ($action === 'enroll') {
        $stmt = $pdo->prepare("INSERT IGNORE INTO enrollments (user_id, course_id) VALUES (?, ?)");
        $stmt->execute([$user_id, $course_id]);
    } elseif ($action === 'unenroll') {
        $stmt = $pdo->prepare("DELETE FROM enrollments WHERE user_id = ? AND course_id = ?");
        $stmt->execute([$user_id, $course_id]);
    }
    header("Location: courses.php");
    exit();
}

// Барлық курстарды алу
$courses = $pdo->query("SELECT * FROM courses")->fetchAll(PDO::FETCH_ASSOC);

// Қолданушы жазылған курстар ID-лерін алу
$enrolledStmt = $pdo->prepare("SELECT course_id FROM enrollments WHERE user_id = ?");
$enrolledStmt->execute([$user_id]);
$enrolled_ids = $enrolledStmt->fetchAll(PDO::FETCH_COLUMN);
?>

<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <title>UniHelper - Оқу курстары</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .courses-container { max-width: 700px; margin: 40px auto; padding: 0 20px; }
        .course-card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.06); margin-bottom: 20px; text-align: center; }
        .course-card h3 { color: #1a237e; margin-bottom: 8px; font-size: 20px; }
        .course-card p { color: #555; font-size: 14px; margin-bottom: 18px; }
        .btn-enroll { background: #1a237e; color: white; border: none; padding: 12px 24px; border-radius: 6px; cursor: pointer; font-weight: bold; width: 100%; font-size: 15px; }
        .btn-enroll:hover { background: #283593; }
        .btn-open { display: block; background: #2e7d32; color: white; padding: 12px 24px; border-radius: 6px; text-decoration: none; font-weight: bold; margin-bottom: 10px; font-size: 15px; }
        .btn-open:hover { background: #1b5e20; }
        .btn-unenroll { background: none; border: none; color: #e53935; cursor: pointer; font-size: 13px; text-decoration: underline; }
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

    <main class="courses-container">
        <h2 style="text-align: center; color: #1a237e; margin-bottom: 25px;">Қолжетімді оқу курстары</h2>

        <?php foreach ($courses as $course): ?>
            <div class="course-card">
                <h3><?= htmlspecialchars($course['title']) ?></h3>
                <p><?= htmlspecialchars($course['description']) ?></p>

                <?php if (in_array($course['id'], $enrolled_ids)): ?>
                    <a href="course_view.php?id=<?= $course['id'] ?>" class="btn-open">📖 Сабақтарды оқу (Кіру)</a>
                    <form method="POST" action="courses.php">
                        <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                        <input type="hidden" name="action" value="unenroll">
                        <button type="submit" class="btn-unenroll">Жазылудан бас тарту</button>
                    </form>
                <?php else: ?>
                    <form method="POST" action="courses.php">
                        <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                        <input type="hidden" name="action" value="enroll">
                        <button type="submit" class="btn-enroll">Курсқа жазылу</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </main>

    <footer>
        <p>&copy; 2026 UniHelper. Барлық құқықтар қорғалған.</p>
    </footer>
</body>
</html>