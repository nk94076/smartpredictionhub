<?php
// /user/ has no page of its own: account.php shows the account, or sends signed-out visitors to login.php.
// (nginx returns "403 Forbidden" for a folder URL without an index file.)
header('Location: account.php', true, 302);
exit;
