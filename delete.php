<?php
require __DIR__ . '/connect.php';

// 1. Read and check the id from the address (?id=3)
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if ($id === false || $id < 1) {
    header('Location: index.php');
    exit;
}

// 2. Load the course so we can name it and find its image
$stmt = $pdo->prepare(
    'SELECT CourseID, CourseName, CourseImage FROM Courses WHERE CourseID = :id'
);
$stmt->execute(['id' => $id]);
$record = $stmt->fetch();
if (!$record) {
    exit('Record not found.');
}

// 3. Delete only when the confirmation form is sent (POST)
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $del = $pdo->prepare('DELETE FROM Courses WHERE CourseID = :id');
        $del->execute(['id' => $id]);

        // The row is gone: now remove its image file from uploads/
        // (old courses may hold a web link, which is not a file to delete)
        $image = $record['CourseImage'] ?? '';
        if ($image !== '' && !preg_match('#^https?://#i', $image)) {
            $path = __DIR__ . '/uploads/' . basename($image);
            if (is_file($path)) {
                unlink($path);
            }
        }

        header('Location: index.php');
        exit;
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $error = 'This record could not be deleted.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Course | Study Corner</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <!-- Header -->
    <header>
        <h1>Study Corner</h1>
        <p>Your place to learn and explore</p>
    </header>

    <!-- Navigation -->
    <nav>
        <a href="index.php">Home</a>
        <a href="index.php#courses">Courses</a>
        <a href="add.php">Add Course</a>
    </nav>

    <main>
        <div class="content">

            <section>

                <h2>Delete Course</h2>

                <?php if ($error): ?>
                    <p class="error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <p>Are you sure you want to delete
                   <strong><?= htmlspecialchars($record['CourseName']) ?></strong>?</p>

                <form method="post">
                    <button type="submit">Yes, delete</button>
                    <a href="index.php">Cancel</a>
                </form>

            </section>

        </div>
    </main>

    <!-- Footer -->
    <footer>
        <p>&copy; 2026 Study Corner | All Rights Reserved</p>
    </footer>

</body>
</html>
