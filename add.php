<?php
require __DIR__ . '/connect.php';

$errors = [];
$name = '';
$level = '';
$duration = '';
$description = '';

// The only levels we accept
$levels = ['Beginner', 'Intermediate', 'Advanced'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $level = trim($_POST['level'] ?? '');
    $duration = trim($_POST['duration'] ?? '');
    $description = trim($_POST['description'] ?? '');

    // Name: required, must fit VARCHAR(100)
    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Course name is required (maximum 100 characters).';
    }

    // Level: must be one of the allowed values
    if (!in_array($level, $levels, true)) {
        $errors[] = 'Please choose a level from the list.';
    }

    // Duration: whole number of weeks, 1 to 100
    $weeks = filter_var($duration, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 100]
    ]);
    if ($weeks === false) {
        $errors[] = 'Duration must be a whole number of weeks (1 to 100).';
    }

    // Description: optional, but keep it a sensible size
    if (mb_strlen($description) > 1000) {
        $errors[] = 'Description must be 1000 characters or fewer.';
    }

    // ---- Secure image upload ----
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

    // Was a file chosen? (an image is optional)
    if ($file !== null && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The upload failed. Please try again.';
        } elseif ($file['size'] > $maxSize) {
            $errors[] = 'File is too large (maximum 2 MB).';
        } else {
            // Check the REAL file type, not just the name the visitor gave it
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            if (!isset($allowed[$mime])) {
                $errors[] = 'Only JPG, PNG or WEBP images are allowed.';
                $mime = null;
            }
        }
    }

    // Move the file only when everything else is valid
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
                'INSERT INTO Courses
                    (CourseName, Level, Duration, CourseDescription, CourseImage)
                 VALUES (:name, :level, :duration, :description, :image)'
            );
            $stmt->execute([
                'name'        => $name,
                'level'       => $level,
                'duration'    => $weeks,
                'description' => $description === '' ? null : $description,
                'image'       => $imageFile, // NULL when no file was chosen
            ]);
            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            // Database failed: remove the file we just saved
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
    <title>Add Course | Study Corner</title>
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

                <h2>Add Course</h2>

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
                        <label for="file">Image (JPG, PNG or WEBP, maximum 2 MB)</label><br>
                        <input type="file" id="file" name="file"
                               accept="image/jpeg,image/png,image/webp">
                    </p>

                    <button type="submit">Add</button>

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
