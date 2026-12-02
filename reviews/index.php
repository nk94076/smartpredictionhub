<?php
// /reviews/ has no page of its own: the list of every reviewed platform is /platform.
// (nginx returns "403 Forbidden" for a folder URL without an index file.)
header('Location: /platform', true, 301);
exit;
