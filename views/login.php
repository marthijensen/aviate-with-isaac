<?php
// Login layout and error banner adapted from Scott's Login.php.
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Aviate with Isaac | Sign In</title>
  <link rel="stylesheet" href="/login.css">
</head>
<body>

  <div class="centered-wrapper">
    <div class="card">
      <h2>Welcome Back</h2>
      <p class="subtitle">Sign in to access your Aviate with Isaac portal</p>

      <!-- Error Banner (Displays when backend sets $error_message) -->
      <?php if (!empty($error_message)): ?>
        <div class="alert-error">
          <?php echo htmlspecialchars($error_message); ?>
        </div>
      <?php endif; ?>

      <form action="/auth/google" method="POST">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token('login_csrf')) ?>">
        <button type="submit" class="btn">Sign in with Google</button>
      </form>
      <p class="subtitle" style="margin-top:1rem; margin-bottom:0; text-align:center;">Authorized personnel only.</p>
    </div>
  </div>

</body>
</html>
