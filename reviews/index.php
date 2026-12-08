<?php
// /reviews/ is the folder of the review pages, and /reviews is also a designed page (reviews.html).
// Without the nginx rules, nginx turns /reviews into /reviews/ (the folder) and would answer
// "403 Forbidden" — so show that same /reviews page here instead.
$_GET['p'] = '/reviews';
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/page.php';
