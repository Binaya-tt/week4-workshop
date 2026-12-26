<?php
require __DIR__ . '/connect.php';

// 1. Read and check the id from the address (?id=3)
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if ($id === false || $id < 1) {
    header('Location: index.php');
    exit;
}

// 2. Load the one course we are editing
$stmt = $pdo->prepare(
    'SELECT CourseID, CourseName, Level, Duration, CourseDescription, CourseImage
     FROM Courses
     WHERE CourseID = :id'
);
$stmt->execute(['id' => $id]);
$record = $stmt->fetch();
if (!$record) {
    exit('Record not found.');
}

// 3. Start the form with the saved values
$errors = [];
$name = $record['CourseName'];
$level = $record['Level'] ?? '';
$duration = (string) $record['Duration'];
$description = $record['CourseDescription'] ?? '';

// The only levels we accept
$levels = ['Beginner', 'Intermediate', 'Advanced'];

// 4. When the form is sent, validate like add.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $level = trim($_POST['level'] ?? '');
    $duration = trim($_POST['duration'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Course name is required (maximum 100 characters).';
    }

    if (!in_array($level, $levels, true)) {
        $errors[] = 'Please choose a level from the list.';
    }

    $weeks = filter_var($duration, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 100]
    ]);
    if ($weeks === false) {
        $errors[] = 'Duration must be a whole number of weeks (1 to 100).';
    }

    if (mb_strlen($description) > 1000) {
        $errors[] = 'Description must be 1000 characters or fewer.';
    }

    // ---- Secure image upload (same rules as add.php) ----
    $maxSize = 2 * 1024 * 1024; // 2 MB
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $imageFile = null;
    $imagePath = null;
    $mime = null;
    $file = $_FILES['file'] ?? null;

    if ($file !== null && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The upload failed. Please try again.';
        } elseif ($file['size'] > $maxSize) {
            $errors[] = 'File is too large (maximum 2 MB).';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            if (!isset($allowed[$mime])) {
                $errors[] = 'Only JPG, PNG or WEBP images are allowed.';
                $mime = null;
            }
        }
    }

    if (!$errors && $mime !== null) {
        $imageFile = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        $imagePath = __DIR__ . '/uploads/' . $imageFile;
        if (!move_uploaded_file($file['tmp_name'], $imagePath)) {
            $errors[] = 'The image could not be saved.';
            $imageFile = null;
            $imagePath = null;
        }
    }

    // Save to the database
    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'UPDATE Courses
                 SET CourseName = :name,
                     Level = :level,
                     Duration = :duration,
                     CourseDescription = :description,
                     CourseImage = COALESCE(:image, CourseImage)
                 WHERE CourseID = :id'
            );
            $stmt->execute([
                'name'        => $name,
                'level'       => $level,
                'duration'    => $weeks,
                'description' => $description === '' ? null : $description,
                'image'       => $imageFile, // NULL keeps the current image
                'id'          => $id,
            ]);

            // A new image was saved: remove the old file from uploads/
            // (old courses may hold a web link, which is not a file to delete)
            $old = $record['CourseImage'] ?? '';
            if ($imageFile !== null && $old !== ''
                && !preg_match('#^https?://#i', $old)) {
                $oldPath = __DIR__ . '/uploads/' . basename($old);
                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }

            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            // Database failed: remove the new file we just saved
            if ($imagePath !== null && is_file($imagePath)) {
                unlink($imagePath);
            }
            error_log($e->getMessage());
            $errors[] = 'The record could not be saved. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Course | Study Corner</title>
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

                <h2>Edit Course</h2>

                <?php if ($errors): ?>
                    <ul class="errors">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data">

                    <p>
                        <label for="name">Course name</label><br>
                        <input type="text" id="name" name="name"
                               value="<?= htmlspecialchars($name) ?>">
                    </p>

                    <p>
                        <label for="level">Level</label><br>
                        <select id="level" name="level">
                            <option value="">Choose a level</option>
                            <?php foreach ($levels as $option): ?>
                                <option value="<?= htmlspecialchars($option) ?>"
                                    <?= $level === $option ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>

                    <p>
                        <label for="duration">Duration (weeks)</label><br>
                        <input type="text" id="duration" name="duration"
                               value="<?= htmlspecialchars($duration) ?>">
                    </p>

                    <p>
                        <label for="description">Description (optional)</label><br>
                        <textarea id="description" name="description"
                                  rows="4" cols="40"><?= htmlspecialchars($description) ?></textarea>
                    </p>

                    <p>
                        <label for="file">New image (JPG, PNG or WEBP, maximum 2 MB)</label><br>
                        <input type="file" id="file" name="file"
                               accept="image/jpeg,image/png,image/webp"><br>
                        <small>Leave empty to keep the current image.</small>
                    </p>

                    <button type="submit">Save changes</button>

                </form>

                <p><a href="index.php">Back to courses</a></p>

            </section>

        </div>
    </main>

    <!-- Footer -->
    <footer>
        <p>&copy; 2026 Study Corner | All Rights Reserved</p>
    </footer>

</body>
</html>
