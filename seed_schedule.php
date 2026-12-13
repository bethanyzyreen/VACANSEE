<?php
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
  exit('Localhost only.');
}

include __DIR__ . "/shared/core/db.php";
include __DIR__ . "/shared/data/courses.php";

$semester = '1st Semester 2026-2027';
$class_times = [['07:30', '09:00'], ['09:00', '10:30'], ['10:30', '12:00'], ['13:00', '14:30'], ['14:30', '16:00'], ['16:00', '17:30']];

$add_section = $pdo->prepare("INSERT INTO sections (name) VALUES (?) ON CONFLICT (name) DO NOTHING");
foreach (array_keys($course_subjects) as $course) {
  for ($year = 1; $year <= 4; $year++) {
    $add_section->execute(["$course $year-1"]);
  }
}

$sections = [];
foreach ($pdo->query("SELECT section_id, name FROM sections") as $section) {
  $course = explode(' ', $section['name'])[0];
  $sections[$course][] = $section['section_id'];
}

$rooms = $pdo->query("SELECT classroom_id, code FROM classrooms c
  WHERE NOT EXISTS (SELECT 1 FROM class_schedules s WHERE s.classroom_id = c.classroom_id AND s.is_active)
  ORDER BY code")->fetchAll();

$insert = $pdo->prepare("INSERT INTO class_schedules
  (classroom_id, section_id, semester, day_of_week, start_time, end_time, subject, instructor)
  VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

$added = 0;
$error = '';

foreach ($rooms as $room) {
  $is_lab = substr($room['code'], 0, 2) == 'CL';
  $choices = [];
  foreach ($course_subjects as $course => $subjects) {
    $subjects = $is_lab ? array_values(array_intersect($subjects, $lab_subjects)) : $subjects;
    if ($subjects && isset($sections[$course])) {
      $choices[$course] = $subjects;
    }
  }
  if (!$choices) {
    continue;
  }

  for ($day = 1; $day <= 6; $day++) {
    foreach ((array) array_rand($class_times, rand(3, 4)) as $slot) {
      $course = array_rand($choices);
      try {
        $insert->execute([
          $room['classroom_id'],
          $sections[$course][array_rand($sections[$course])],
          $semester,
          $day,
          $class_times[$slot][0],
          $class_times[$slot][1],
          $choices[$course][array_rand($choices[$course])],
          '',
        ]);
        $added++;
      } catch (PDOException $e) {
        $error = $e->getMessage();
      }
    }
  }
}

echo "Added $added classes.";
if ($error) {
  echo '<br>Last skipped reason: ' . htmlspecialchars($error);
}