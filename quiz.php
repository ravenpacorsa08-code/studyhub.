<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id   = $_SESSION['user_id'];
$course_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$course_id) { header('Location: dashboard.php'); exit; }

// Validate course
$cstmt = mysqli_prepare($conn, "SELECT * FROM courses WHERE id = ?");
mysqli_stmt_bind_param($cstmt, 'i', $course_id);
mysqli_stmt_execute($cstmt);
$course = mysqli_fetch_assoc(mysqli_stmt_get_result($cstmt));
if (!$course) { header('Location: dashboard.php'); exit; }

$score     = null;
$total     = null;
$results   = [];
$submitted = false;
$time_used = 0; 

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_quiz'])) {
    $submitted  = true;
    $score      = 0;
    $time_used  = isset($_POST['time_used']) ? (int)$_POST['time_used'] : 0;

    $question_ids = isset($_POST['question_ids']) ? explode(',', $_POST['question_ids']) : [];
    $total = count($question_ids);

    foreach ($question_ids as $qid) {
        $qid = (int)$qid;
        $qr  = mysqli_query($conn, "SELECT * FROM questions WHERE id = $qid");
        $q   = mysqli_fetch_assoc($qr);
        if (!$q) continue;

        $user_answer = isset($_POST["answer_$qid"]) ? strtolower(trim($_POST["answer_$qid"])) : '';
        $correct     = strtolower($q['correct_answer']);
        $is_correct  = ($user_answer === $correct);
        if ($is_correct) $score++;

        $results[] = [
            'question'       => $q['question_text'],
            'options'        => [
                'a' => $q['option_a'],
                'b' => $q['option_b'],
                'c' => $q['option_c'],
                'd' => $q['option_d'],
            ],
            'user_answer'    => $user_answer,
            'correct_answer' => $correct,
            'is_correct'     => $is_correct,
        ];
    }

    $save = mysqli_prepare($conn,
        "INSERT INTO quiz_results (user_id, course_id, score, total) VALUES (?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($save, 'iiii', $user_id, $course_id, $score, $total);
    mysqli_stmt_execute($save);
}

if (!$submitted) {
    $qresult   = mysqli_query($conn,
        "SELECT * FROM questions WHERE course_id = $course_id ORDER BY RAND() LIMIT 20"
    );
    $questions = mysqli_fetch_all($qresult, MYSQLI_ASSOC);
}

$timer_seconds = 900;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Quiz — <?= htmlspecialchars($course['title']) ?> — StudyHub</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  :root {
    --bg: #0d0f14; --card: #161921; --card2: #1c2030; --border: #252a35;
    --accent: #4ade80; --accent2: #22d3ee; --warn: #f59e0b; --err: #f87171;
    --text: #f0f4ff; --muted: #6b7280;
  }
  body {
    background: var(--bg); color: var(--text);
    font-family: 'DM Sans', sans-serif; min-height: 100vh;
    background-image: radial-gradient(ellipse at 80% 0%, rgba(34,211,238,0.05) 0%, transparent 50%);
  }

  nav {
    display: flex; align-items: center; justify-content: space-between;
    padding: 1rem 2rem; border-bottom: 1px solid var(--border);
    background: rgba(13,15,20,0.92); backdrop-filter: blur(10px);
    position: sticky; top: 0; z-index: 100;
  }
  .logo {
    font-family: 'Syne', sans-serif; font-size: 1.4rem; font-weight: 800;
    background: linear-gradient(135deg, var(--accent), var(--accent2));
    -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
    text-decoration: none;
  }
  .nav-right { display: flex; align-items: center; gap: 1.5rem; }
  .back-link { font-size: 0.85rem; color: var(--muted); text-decoration: none; transition: color 0.2s; }
  .back-link:hover { color: var(--text); }

  .timer-wrap {
    display: flex; align-items: center; gap: 0.5rem;
    background: var(--card); border: 1px solid var(--border);
    border-radius: 10px; padding: 0.4rem 0.9rem;
    font-family: 'Syne', sans-serif; font-size: 1rem; font-weight: 800;
    transition: border-color 0.3s;
  }
  .timer-wrap.warning { border-color: var(--warn); color: var(--warn); }
  .timer-wrap.danger  { border-color: var(--err);  color: var(--err); animation: pulse 0.8s infinite; }
  .timer-icon { font-size: 1rem; }
  @keyframes pulse { 0%,100% { opacity:1; } 50% { opacity:0.5; } }

  main { max-width: 760px; margin: 0 auto; padding: 2.5rem 1.5rem; }

  .quiz-badge {
    display: inline-block; font-size: 0.75rem; font-weight: 600; color: var(--accent2);
    background: rgba(34,211,238,0.08); border: 1px solid rgba(34,211,238,0.15);
    border-radius: 20px; padding: 0.25rem 0.75rem; margin-bottom: 0.75rem;
  }
  h1 {
    font-family: 'Syne', sans-serif; font-size: 1.9rem; font-weight: 800;
    margin-bottom: 0.4rem; line-height: 1.2;
  }
  .quiz-sub { color: var(--muted); margin-bottom: 2rem; font-size: 0.9rem; }

  .quiz-progress {
    background: var(--border); border-radius: 99px; height: 4px;
    margin-bottom: 2rem; overflow: hidden;
  }
  .quiz-progress-fill {
    height: 100%; border-radius: 99px;
    background: linear-gradient(90deg, var(--accent), var(--accent2));
    transition: width 0.4s ease;
  }

  .score-card {
    background: var(--card); border: 1px solid var(--border);
    border-radius: 20px; padding: 2.5rem; text-align: center; margin-bottom: 2.5rem;
  }
  .score-num-big {
    font-family: 'Syne', sans-serif; font-size: 4rem; font-weight: 800;
    background: linear-gradient(135deg, var(--accent), var(--accent2));
    -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
    line-height: 1; margin-bottom: 0.5rem;
  }
  .score-label { font-size: 1rem; color: var(--muted); margin-bottom: 0.5rem; }
  .score-msg { font-family: 'Syne', sans-serif; font-size: 1.3rem; font-weight: 700; margin-bottom: 0.75rem; }
  .score-time { font-size: 0.82rem; color: var(--muted); margin-bottom: 1.5rem; }

  .pass-badge {
    display: inline-block; padding: 0.4rem 1.2rem; border-radius: 20px;
    font-size: 0.9rem; font-weight: 700; margin-bottom: 1.5rem;
  }
  .pass-badge.passed { background: rgba(74,222,128,0.12); color: var(--accent); border: 1px solid rgba(74,222,128,0.3); }
  .pass-badge.failed { background: rgba(248,113,113,0.12); color: var(--err);  border: 1px solid rgba(248,113,113,0.3); }

  .score-actions { display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap; }
  .btn {
    display: inline-block; padding: 0.75rem 1.5rem; border-radius: 12px;
    font-family: 'DM Sans', sans-serif; font-size: 0.9rem; font-weight: 700;
    text-decoration: none; border: none; cursor: pointer; transition: opacity 0.2s;
  }
  .btn-primary { background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #0d0f14; }
  .btn-secondary { background: var(--card2); color: var(--text); border: 1px solid var(--border); }
  .btn:hover { opacity: 0.85; }

  .summary-row {
    display: flex; gap: 0.75rem; margin-bottom: 2rem; flex-wrap: wrap;
  }
  .summary-pill {
    display: flex; align-items: center; gap: 0.4rem;
    padding: 0.5rem 1rem; border-radius: 10px; font-size: 0.85rem; font-weight: 600;
  }
  .pill-correct { background: rgba(74,222,128,0.1); color: var(--accent); border: 1px solid rgba(74,222,128,0.2); }
  .pill-wrong   { background: rgba(248,113,113,0.1); color: var(--err);  border: 1px solid rgba(248,113,113,0.2); }
  .pill-skipped { background: rgba(107,114,128,0.1); color: var(--muted);border: 1px solid rgba(107,114,128,0.2); }

  .review-heading {
    font-family: 'Syne', sans-serif; font-size: 1.2rem; font-weight: 800; margin-bottom: 1.25rem;
  }
  .question-card {
    background: var(--card); border: 1px solid var(--border);
    border-radius: 16px; padding: 1.75rem; margin-bottom: 1.5rem;
  }
  .q-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem; }
  .q-num { font-size: 0.8rem; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: 0.06em; }
  .q-pts {
    font-size: 0.8rem; font-weight: 700; padding: 0.2rem 0.6rem; border-radius: 6px;
  }
  .q-pts.got-it  { background: rgba(74,222,128,0.1); color: var(--accent); border: 1px solid rgba(74,222,128,0.2); }
  .q-pts.missed  { background: rgba(248,113,113,0.1); color: var(--err);  border: 1px solid rgba(248,113,113,0.2); }
  .q-pts.skipped { background: rgba(107,114,128,0.1); color: var(--muted); border: 1px solid rgba(107,114,128,0.2); }

  .q-text { font-size: 1rem; font-weight: 600; margin-bottom: 1.5rem; line-height: 1.6; color: var(--text); }

  .legend-row {
    display: flex; flex-wrap: wrap; gap: 0.6rem; margin-bottom: 1.25rem;
  }
  .legend-badge {
    display: inline-flex; align-items: center; gap: 0.5rem;
    padding: 0.35rem 0.85rem 0.35rem 0.35rem;
    border-radius: 20px; font-size: 0.75rem; font-weight: 700;
  }
  .legend-num {
    display: flex; align-items: center; justify-content: center;
    width: 22px; height: 22px; border-radius: 50%;
    background: rgba(0,0,0,0.3); color: #fff; font-size: 0.7rem; font-weight: 800;
  }
  .legend-correct { background: var(--accent); color: #0d0f14; }
  .legend-correct .legend-num { background: rgba(0,0,0,0.2); color: #0d0f14; }
  .legend-wrong   { background: var(--err); color: #fff; }
  .legend-wrong .legend-num { background: rgba(0,0,0,0.2); }
  .legend-answer  { background: var(--card2); color: var(--accent); border: 1px solid rgba(74,222,128,0.3); }
  .legend-answer .legend-num { background: rgba(74,222,128,0.2); color: var(--accent); }
  .legend-skip    { background: var(--card2); color: var(--muted); border: 1px solid var(--border); }
  .legend-skip .legend-num { background: var(--border); color: var(--muted); }

  .opt-icon { margin-left: auto; font-size: 0.95rem; font-weight: 800; flex-shrink: 0; }
  .icon-right { color: var(--accent); }
  .icon-wrong { color: var(--err); }


  .correct-callout {
    margin-top: 1rem; padding: 0.75rem 1rem;
    background: rgba(74,222,128,0.07); border: 1px solid rgba(74,222,128,0.25);
    border-radius: 10px; font-size: 0.875rem; color: var(--accent); line-height: 1.5;
  }
  .correct-callout strong { color: var(--text); }

  .options { display: flex; flex-direction: column; gap: 0.5rem; }
  .option-row {
    display: flex; align-items: center; gap: 0.9rem;
    padding: 0.75rem 1rem; border: 1px solid var(--border);
    border-radius: 10px; cursor: default; transition: border-color 0.15s, background 0.15s;
  }

  label.option-row { cursor: pointer; user-select: none; }
  label.option-row:hover { border-color: var(--accent2); background: rgba(34,211,238,0.04); }
  label.option-row input[type="radio"] { display: none; }
  label.option-row:has(input:checked) { border-color: var(--accent2); background: rgba(34,211,238,0.06); }
  label.option-row:has(input:checked) .opt-key { background: var(--accent2); color: #0d0f14; }
  label.option-row:has(input:checked) .opt-text { color: var(--accent2); }

  .opt-user-correct { border-color: var(--accent) !important; background: rgba(74,222,128,0.10) !important; }
  .opt-user-correct .opt-key { background: var(--accent) !important; color: #0d0f14 !important; }
  .opt-user-correct .opt-text { color: var(--accent) !important; font-weight: 600; }

  .opt-user-wrong { border-color: var(--err) !important; background: rgba(248,113,113,0.10) !important; }
  .opt-user-wrong .opt-key { background: var(--err) !important; color: #fff !important; }
  .opt-user-wrong .opt-text { color: var(--err) !important; font-weight: 600; }

  .opt-correct-answer { border-color: var(--accent) !important; background: rgba(74,222,128,0.07) !important; }
  .opt-correct-answer .opt-key { background: var(--accent) !important; color: #0d0f14 !important; }
  .opt-correct-answer .opt-text { color: var(--accent) !important; font-weight: 600; }

  .opt-key {
    display: flex; align-items: center; justify-content: center;
    width: 30px; height: 30px; border-radius: 7px;
    background: var(--card2); font-size: 0.78rem; font-weight: 700;
    color: var(--muted); flex-shrink: 0;
  }
  .opt-text { font-size: 0.9rem; line-height: 1.4; flex: 1; }

  /* SUBMIT */
  .submit-wrap { text-align: center; margin-top: 2rem; padding-bottom: 2rem; }
  .btn-submit {
    background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #0d0f14;
    border: none; padding: 1rem 3rem; border-radius: 12px;
    font-family: 'Syne', sans-serif; font-size: 1.1rem; font-weight: 800;
    cursor: pointer; transition: opacity 0.2s, transform 0.15s;
  }
  .btn-submit:hover { opacity: 0.88; transform: translateY(-1px); }

  .divider { border: none; border-top: 1px solid var(--border); margin: 2rem 0; }

  .empty-box {
    color: var(--muted); background: var(--card); border: 1px solid var(--border);
    border-radius: 16px; padding: 2rem; text-align: center;
  }
</style>
</head>
<body>

<nav>
  <a href="dashboard.php" class="logo">StudyHub</a>
  <div class="nav-right">
    <?php if (!$submitted): ?>
      <div class="timer-wrap" id="timerBox">
        <span class="timer-icon">⏱️</span>
        <span id="timerDisplay">10:00</span>
      </div>
    <?php endif; ?>
    <a href="dashboard.php" class="back-link">← Dashboard</a>
  </div>
</nav>

<main>
  <div class="quiz-badge">📝 Quiz</div>
  <h1><?= htmlspecialchars($course['title']) ?></h1>

  <?php if ($submitted): ?>

  <?php
    $pct    = $total > 0 ? round($score / $total * 100) : 0;
    $passed = $pct >= 50;
    if ($pct >= 90)      $msg = "🏆 Excellent work!";
    elseif ($pct >= 75)  $msg = "👍 Great job!";
    elseif ($pct >= 50)  $msg = "📚 You passed! Keep it up.";
    else                 $msg = "💪 Don't give up — try again!";

    $mins = floor($time_used / 60);
    $secs = $time_used % 60;
    $time_str = $mins . 'm ' . str_pad($secs, 2, '0', STR_PAD_LEFT) . 's';

    $correct_count = array_sum(array_column($results, 'is_correct'));
    $wrong_count   = count(array_filter($results, fn($r) => !$r['is_correct'] && $r['user_answer'] !== ''));
    $skipped_count = count(array_filter($results, fn($r) => $r['user_answer'] === ''));
  ?>

  <div class="score-card">
    <div class="score-num-big"><?= $score ?>/<?= $total ?></div>
    <div class="score-label"><?= $pct ?>% correct</div>
    <div class="score-msg"><?= $msg ?></div>
    <div class="pass-badge <?= $passed ? 'passed' : 'failed' ?>">
      <?= $passed ? '✅ PASSED' : '❌ FAILED' ?>
    </div>
    <div class="score-time">⏱️ Time used: <?= $time_str ?></div>
    <div class="score-actions">
      <a href="quiz.php?id=<?= $course_id ?>" class="btn btn-primary">🚀 Start Quiz Again</a>
      <a href="dashboard.php" class="btn btn-secondary">← Dashboard</a>
    </div>
  </div>

  <div class="summary-row">
    <span class="summary-pill pill-correct">✅ Correct: <?= $correct_count ?></span>
    <span class="summary-pill pill-wrong">❌ Wrong: <?= $wrong_count ?></span>
    <?php if ($skipped_count > 0): ?>
      <span class="summary-pill pill-skipped">⬜ Skipped: <?= $skipped_count ?></span>
    <?php endif; ?>
  </div>

  <hr class="divider">
  <div class="review-heading">📋 Question Review</div>

  <?php foreach ($results as $i => $r):
    $ua      = $r['user_answer'];
    $ca      = $r['correct_answer'];
    $skipped = ($ua === '');
    $pts_cls = $r['is_correct'] ? 'got-it' : ($skipped ? 'skipped' : 'missed');
    $pts_txt = $r['is_correct'] ? '1 / 1 pts' : '0 / 1 pts';

    $correct_text = $r['options'][$ca] ?? '';
  ?>
  <div class="question-card">
    <div class="q-header">
      <span class="q-num">Question <?= $i + 1 ?></span>
      <span class="q-pts <?= $pts_cls ?>"><?= $pts_txt ?></span>
    </div>

    <div class="q-text"><?= htmlspecialchars($r['question']) ?></div>

    <div class="legend-row">
      <?php if ($r['is_correct']): ?>
        <span class="legend-badge legend-correct">
          <span class="legend-num">✓</span> Your answer is correct!
        </span>
      <?php else: ?>
        <?php if (!$skipped): ?>
          <span class="legend-badge legend-wrong">
            <span class="legend-num">✗</span> You Answered: <?= strtoupper($ua) ?>
          </span>
        <?php else: ?>
          <span class="legend-badge legend-skip">
            <span class="legend-num">–</span> Skipped
          </span>
        <?php endif; ?>
        <span class="legend-badge legend-answer">
          <span class="legend-num">✓</span> Correct Answer: <?= strtoupper($ca) ?>
        </span>
      <?php endif; ?>
    </div>

    <div class="options">
      <?php foreach ($r['options'] as $key => $opt):
        if ($opt === null || $opt === '') continue;

        if ($key === $ca && $key === $ua) {
          // ✅ User picked correctly
          $cls  = 'opt-user-correct';
          $icon = '✓';
        } elseif ($key === $ua && $key !== $ca) {
          // ❌ User's wrong pick
          $cls  = 'opt-user-wrong';
          $icon = '✗';
        } elseif ($key === $ca) {
          // 🟢 Correct answer (user missed)
          $cls  = 'opt-correct-answer';
          $icon = '✓';
        } else {
          $cls  = '';
          $icon = '';
        }
      ?>
      <div class="option-row <?= $cls ?>">
        <span class="opt-key"><?= strtoupper($key) ?></span>
        <span class="opt-text"><?= htmlspecialchars($opt) ?></span>
        <?php if ($icon): ?>
          <span class="opt-icon <?= $key === $ua && !$r['is_correct'] ? 'icon-wrong' : 'icon-right' ?>"><?= $icon ?></span>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    <?php if (!$r['is_correct'] && $correct_text): ?>
    <div class="correct-callout">
      ✅ The correct answer is: <strong><?= strtoupper($ca) ?> — <?= htmlspecialchars($correct_text) ?></strong>
    </div>
    <?php endif; ?>

  </div>
  <?php endforeach; ?>

  <?php else: ?>
  <p class="quiz-sub">Answer all questions. The timer will auto-submit when it runs out.</p>

  <?php if (empty($questions)): ?>
    <div class="empty-box">
      No questions available for this course yet.
      <br><br>
      <a href="dashboard.php" class="btn btn-secondary">← Back to Dashboard</a>
    </div>
  <?php else: ?>

    <div class="quiz-progress">
      <div class="quiz-progress-fill" id="progressFill" style="width:0%"></div>
    </div>

    <form method="POST" id="quizForm">
      <input type="hidden" name="question_ids"
             value="<?= implode(',', array_column($questions, 'id')) ?>">
      <input type="hidden" name="time_used" id="timeUsedInput" value="0">

      <?php foreach ($questions as $i => $q): ?>
      <div class="question-card" id="qcard_<?= $i ?>">
        <div class="q-header">
          <span class="q-num">Question <?= $i + 1 ?> of <?= count($questions) ?></span>
        </div>
        <div class="q-text"><?= htmlspecialchars($q['question_text']) ?></div>
        <div class="options">
          <?php foreach (['a','b','c','d'] as $opt): ?>
            <?php if (!empty($q['option_' . $opt])): ?>
            <label class="option-row" data-qindex="<?= $i ?>">
              <input type="radio" name="answer_<?= $q['id'] ?>" value="<?= $opt ?>"
                     onchange="updateProgress()">
              <span class="opt-key"><?= strtoupper($opt) ?></span>
              <span class="opt-text"><?= htmlspecialchars($q['option_' . $opt]) ?></span>
            </label>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>

      <div class="submit-wrap">
        <button type="submit" name="submit_quiz" class="btn-submit" id="submitBtn">
          Submit Quiz →
        </button>
      </div>
    </form>
  <?php endif; ?>
  <?php endif; ?>
</main>

<?php if (!$submitted): ?>
<script>
const TOTAL_SECONDS = <?= $timer_seconds ?>;
let secondsLeft = TOTAL_SECONDS;
let secondsElapsed = 0;

const timerDisplay = document.getElementById('timerDisplay');
const timerBox     = document.getElementById('timerBox');
const timeInput    = document.getElementById('timeUsedInput');
const form         = document.getElementById('quizForm');

function formatTime(s) {
  const m = Math.floor(s / 60);
  const sec = s % 60;
  return m + ':' + String(sec).padStart(2, '0');
}

function tick() {
  secondsLeft--;
  secondsElapsed++;
  if (timeInput) timeInput.value = secondsElapsed;

  timerDisplay.textContent = formatTime(secondsLeft);

  timerBox.classList.remove('warning', 'danger');
  if (secondsLeft <= 60)      timerBox.classList.add('danger');
  else if (secondsLeft <= 180) timerBox.classList.add('warning');

  if (secondsLeft <= 0) {
    clearInterval(timerInterval);
    timerDisplay.textContent = '0:00';
    if (form) form.submit();
  }
}

const timerInterval = setInterval(tick, 1000);

const totalQuestions = <?= !$submitted && !empty($questions) ? count($questions) : 0 ?>;

function updateProgress() {
  const answered = document.querySelectorAll('input[type="radio"]:checked').length;
  const pct = totalQuestions > 0 ? (answered / totalQuestions) * 100 : 0;
  const fill = document.getElementById('progressFill');
  if (fill) fill.style.width = pct + '%';
}

// Save time on submit (manual)
const submitBtn = document.getElementById('submitBtn');
if (submitBtn) {
  submitBtn.addEventListener('click', () => {
    if (timeInput) timeInput.value = secondsElapsed;
  });
}
</script>
<?php endif; ?>

</body>
</html>