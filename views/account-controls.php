<?php
// Greeting, role badge and POST logout form adapted from Scott's dashboard.php.
$account = class_exists(Auth::class, false) ? Auth::user() : null;
if ($account !== null):
    $user_name = $account['full_name'];
    $user_role = $account['role'];
?>
    <div class="aviate-account">
      <span>Hello, <strong><?php echo htmlspecialchars($user_name); ?></strong></span>
      <span class="aviate-role-badge"><?php echo htmlspecialchars($user_role); ?></span>

      <!-- Sign Out Form/Link -->
      <form action="/logout" method="POST" style="margin: 0;">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token('logout_csrf')) ?>">
        <button type="submit" class="aviate-signout">Sign Out</button>
      </form>
    </div>
<?php endif; ?>
