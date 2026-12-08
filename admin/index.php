<?php
// /admin/ has no page of its own: send signed-in admins to the dashboard, everyone else to the login form.
// (nginx returns "403 Forbidden" for a folder URL without an index file.)
header('Location: dashboard.php', true, 302);
exit;
