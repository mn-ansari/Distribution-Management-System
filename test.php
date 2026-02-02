<?php
$hash = '$2y$10$TIxFZCH5EpQ9EhvYBr4c/.MTMyEBuvTm7XgVVh41mVAnDkImKsBIa';

var_dump(password_verify('admin123', $hash));
