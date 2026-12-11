<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
header('Content-Type: text/html; charset=UTF-8');

$errors = $_SESSION['form_errors'] ?? [];
$old = $_SESSION['form_old'] ?? [];
$success = $_SESSION['form_success'] ?? false;
unset($_SESSION['form_errors'], $_SESSION['form_old'], $_SESSION['form_success']);

function field_value(array $old, string $key): string
{
    return escape(is_string($old[$key] ?? null) ? $old[$key] : '');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Application | MEDICONNECT</title>
  <link rel="stylesheet" href="/assets/style.css?v=2">
  <script defer src="/assets/form.js"></script>
</head>
<body>
  <main class="card">
    <header>
      <p class="eyebrow">MEDICONNECT</p>
      <h1>Submit your application</h1>
      <p>Fields marked with * are required. Use fictitious data during testing.</p>
    </header>
    <nav aria-label="Staff access"><a class="button-link button-link-secondary" href="/login.php">Staff sign in</a></nav>

    <?php if ($success): ?>
      <div class="notice success" role="status">Your application was submitted successfully.</div>
    <?php endif; ?>
    <?php if (isset($errors['_form'])): ?>
      <div class="notice error" role="alert"><?= escape($errors['_form']) ?></div>
    <?php endif; ?>

    <form action="/submit.php" method="post" enctype="multipart/form-data" id="application-form">
      <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
      <div class="grid">
        <?php
        $fields = [
            'first_name' => ['First name', 'text', 100, true],
            'last_name' => ['Last name', 'text', 100, true],
            'birth_date' => ['Date of birth', 'date', null, false],
            'birth_place' => ['Place of birth', 'text', 150, false],
            'education_level' => ['Education / degree', 'text', 150, false],
            'postal_address' => ['Postal address', 'text', 2000, false],
            'email' => ['Email address', 'email', 254, true],
            'social_security_number' => ['Social security number', 'text', 32, false],
            'phone_number' => ['Phone number', 'tel', 32, false],
        ];
        foreach ($fields as $key => [$label, $type, $max, $required]):
        ?>
          <div class="field <?= $key === 'postal_address' ? 'wide' : '' ?>">
            <label for="<?= escape($key) ?>"><?= escape($label) ?><?= $required ? ' *' : '' ?></label>
            <input id="<?= escape($key) ?>" name="<?= escape($key) ?>" type="<?= escape($type) ?>"
              value="<?= field_value($old, $key) ?>" <?= $required ? 'required' : '' ?>
              <?= $max ? 'maxlength="' . (int) $max . '"' : '' ?>
              <?= isset($errors[$key]) ? 'aria-invalid="true" aria-describedby="error-' . escape($key) . '"' : '' ?>>
            <?php if (isset($errors[$key])): ?>
              <span class="field-error" id="error-<?= escape($key) ?>"><?= escape($errors[$key]) ?></span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <div class="field wide">
          <label for="cv">Resume / CV (PDF, up to 5 MB) *</label>
          <input id="cv" name="cv" type="file" accept=".pdf,application/pdf" required
            <?= isset($errors['cv']) ? 'aria-invalid="true" aria-describedby="error-cv"' : '' ?>>
          <?php if (isset($errors['cv'])): ?>
            <span class="field-error" id="error-cv"><?= escape($errors['cv']) ?></span>
          <?php endif; ?>
        </div>
      </div>
      <button type="submit">Submit application</button>
    </form>
  </main>
</body>
</html>
