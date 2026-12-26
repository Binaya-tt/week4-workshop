<?php

require_once 'functions.php';
require __DIR__ . '/connect.php';

// Old courses store a full web address; uploaded ones store only a filename
function courseImageUrl($image) {
    if ($image === '' || $image === null) {
        return '';
    }
    if (preg_match('#^https?://#i', $image)) {
        return $image;
    }
    return 'uploads/' . rawurlencode($image);
}

// Turn one database row into the shape the page uses
function buildCourse($row) {
    return [
        "id"          => $row['CourseID'],
        "title"       => $row['CourseName'],
        "description" => $row['CourseDescription'] ?? '',
        "image"       => courseImageUrl($row['CourseImage'] ?? ''),
        "alt"         => ($row['CourseAlt'] ?? '') !== '' ? $row['CourseAlt'] : $row['CourseName'],
        "category"    => [
            "Level"  => $row['Level'] ?? '',
            "Length" => formatDuration((int) $row['Duration'])
        ]
    ];
}

// ---- Search, filter and pagination (for the Our Courses section) ----
$levels = ['Beginner', 'Intermediate', 'Advanced'];

$search = trim($_GET['q'] ?? '');
$filter = trim($_GET['filter'] ?? '');
if (!in_array($filter, $levels, true)) {
    $filter = ''; // ignore anything that is not on the allowed list
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 3; // small so you can see paging work; change to 10 when finished

$where = [];
$params = [];
if ($search !== '') {
    $where[] = 'CourseName LIKE :search';
    $params['search'] = '%' . $search . '%';
}
if ($filter !== '') {
    $where[] = 'Level = :filter';
    $params['filter'] = $filter;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$fromSql = ' FROM Courses';

// How many courses match? (this decides the number of pages)
$count = $pdo->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
$count->execute($params);
$totalRecords = (int) $count->fetchColumn();
$totalPages = max(1, (int) ceil($totalRecords / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Get only the courses for this page
$sql = 'SELECT CourseID, CourseName, CourseDescription,
               CourseImage, CourseAlt, Level, Duration'
     . $fromSql . $whereSql
     . ' ORDER BY CourseID LIMIT :limit OFFSET :offset';

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue(':' . $key, $value);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$featuredCourses = array_map('buildCourse', $stmt->fetchAll());

// All courses: used by the Beginner, Course at a Glance and total sections
$allStmt = $pdo->query(
    'SELECT CourseID, CourseName, CourseDescription,
            CourseImage, CourseAlt, Level, Duration
     FROM Courses
     ORDER BY CourseID'
);
$allCourses = array_map('buildCourse', $allStmt->fetchAll());

// Beginner courses
$beginnerCourses = getCoursesByLevel($allCourses, "Beginner");

// Course summaries
$courseSummaries = getCourseSummaries($allCourses);

// Total study time
$totalWeeks = getTotalWeeks($allCourses);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Study Corner</title>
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
        <a href="#home">Home</a>
        <a href="#courses">Courses</a>
        <a href="#resources">Resources</a>
        <a href="#media">Media</a>
        <a href="#about">About</a>
        <a href="add.php">Add Course</a>
    </nav>

    <!-- Main Content -->
    <main id="home">

        <div class="content">

            <!-- Welcome Section -->
            <section class="welcome">

                <div class="welcome-text">
                    <h2>Welcome to Study Corner</h2>

                    <p>
                        Welcome to Study Corner! This website provides
                        students with useful study materials, online
                        courses and learning resources.
                    </p>
                </div>

                <img src="https://images.unsplash.com/photo-1434030216411-0b793f4b4173?w=900"
                     alt="Student studying at a desk">

            </section>

            <!-- Courses Section -->
            <section id="courses" class="full">

                <h2>Our Courses</h2>

                <form method="get" action="index.php#courses">
                    <input type="search" name="q" placeholder="Search courses"
                           value="<?= htmlspecialchars($search) ?>">
                    <select name="filter">
                        <option value="">All levels</option>
                        <?php foreach ($levels as $option): ?>
                            <option value="<?= htmlspecialchars($option) ?>"
                                <?= $filter === $option ? 'selected' : '' ?>>
                                <?= htmlspecialchars($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Search</button>
                    <a href="index.php#courses">Reset</a>
                </form>

                <?php if (!$featuredCourses): ?>
                    <p>No records found.</p>
                <?php endif; ?>

                <div class="courses">

                    <?php foreach ($featuredCourses as $course): ?>

                        <article>

                            <?php if (!empty($course['image'])): ?>
                                <img src="<?= htmlspecialchars($course['image']) ?>"
                                     alt="<?= htmlspecialchars($course['alt']) ?>">
                            <?php endif; ?>

                            <h3><?= htmlspecialchars($course['title']) ?></h3>

                            <p><?= htmlspecialchars($course['description']) ?></p>

                            <p>
                                <strong>Level:</strong>
                                <?= htmlspecialchars($course['category']['Level']) ?>
                            </p>

                            <p>
                                <strong>Length:</strong>
                                <?= htmlspecialchars($course['category']['Length']) ?>
                            </p>

                            <a href="https://www.w3schools.com/">
                                Learn More
                            </a>

                            <a href="edit.php?id=<?= (int) $course['id'] ?>">Edit</a>
                            <a href="delete.php?id=<?= (int) $course['id'] ?>">Delete</a>

                        </article>

                    <?php endforeach; ?>

                </div>

                <?php if ($totalPages > 1): ?>
                    <p class="pagination">Page:
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php
                            $linkParams = ['page' => $i];
                            if ($search !== '') {
                                $linkParams['q'] = $search;
                            }
                            if ($filter !== '') {
                                $linkParams['filter'] = $filter;
                            }
                            $url = 'index.php?' . http_build_query($linkParams) . '#courses';
                            ?>
                            <a href="<?= htmlspecialchars($url) ?>"><?= $i ?></a>
                        <?php endfor; ?>
                    </p>
                <?php endif; ?>

            </section>

            <!-- Beginner Courses -->
            <section class="full">

                <h2>Beginner Courses</h2>

                <div class="courses">

                    <?php foreach ($beginnerCourses as $course): ?>

                        <article>

                            <?php if (!empty($course['image'])): ?>
                                <img src="<?= htmlspecialchars($course['image']) ?>"
                                     alt="<?= htmlspecialchars($course['alt']) ?>">
                            <?php endif; ?>

                            <h3><?= htmlspecialchars($course['title']) ?></h3>

                            <p><?= htmlspecialchars($course['description']) ?></p>

                            <p>
                                <strong>Level:</strong>
                                <?= htmlspecialchars($course['category']['Level']) ?>
                            </p>

                            <p>
                                <strong>Length:</strong>
                                <?= htmlspecialchars($course['category']['Length']) ?>
                            </p>

                        </article>

                    <?php endforeach; ?>

                </div>

            </section>

            <!-- Course at a Glance -->
            <section class="full">

                <h2>Course at a Glance</h2>

                <ul>

                    <?php foreach ($courseSummaries as $summary): ?>

                        <li><?= htmlspecialchars($summary) ?></li>

                    <?php endforeach; ?>

                </ul>

                <p class="total-time">
                    Total study time: <?= $totalWeeks ?> weeks
                </p>

            </section>

            <!-- Resources Section -->
            <section id="resources">

                <h2>Study Resources</h2>

                <p>Useful websites for students:</p>

                <ul>
                    <li>
                        <a href="https://www.w3schools.com/">W3Schools</a>
                    </li>

                    <li>
                        <a href="https://www.khanacademy.org/">Khan Academy</a>
                    </li>

                    <li>
                        <a href="https://www.wikipedia.org/">Wikipedia</a>
                    </li>

                    <li>
                        <a href="https://www.coursera.org/">Coursera</a>
                    </li>
                </ul>

            </section>

            <!-- About Section -->
            <section id="about">

                <h2>About Us</h2>

                <p>
                    Study Corner is a simple learning platform made
                    to help students find useful educational materials
                    and improve their knowledge.
                </p>

                <p>
                    Our aim is to make learning easy and interesting
                    for every student.
                </p>

            </section>

            <!-- Media Section -->
            <section id="media" class="full">

                <h2>Learning Media</h2>

                <div class="media-content">

                    <figure>

                        <img src="https://images.unsplash.com/photo-1509062522246-3755977927d7?w=900"
                             alt="Students learning in a classroom">

                        <figcaption>
                            Students learning together in a classroom.
                        </figcaption>

                    </figure>

                    <div class="media-details">

                        <h3>W3Schools HTML Tutorial Video</h3>

                        <p>Watch this video to learn HTML.</p>

                        <div class="video-container">

                            <iframe
                                src="https://www.youtube-nocookie.com/embed/BzYMFd-lQL4"
                                title="HTML Tutorial"
                                allowfullscreen>
                            </iframe>

                        </div>

                        <h3>Educational Audio</h3>

                        <p>Listen to this English learning lesson.</p>

                        <audio controls>

                            <source src="https://downloads.bbc.co.uk/learningenglish/features/6min/170803_6min_english_talk_download.mp3"
                                    type="audio/mpeg">

                            Your browser does not support audio.

                        </audio>

                    </div>

                </div>

            </section>

        </div>

        <!-- Study Tips -->
        <aside>

            <h2>Study Tips</h2>

            <ul>
                <li>Study every day.</li>
                <li>Read books regularly.</li>
                <li>Take short breaks.</li>
                <li>Practice what you learn.</li>
                <li>Make a daily timetable.</li>
            </ul>

            <h3>Notice</h3>

            <p>
                Keep learning and achieve your goals!
            </p>

        </aside>

    </main>

    <!-- Footer -->
    <footer>
        <p>&copy; 2026 Study Corner | All Rights Reserved</p>
    </footer>

</body>
</html>
