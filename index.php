<?php
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/Http/PublicRoutes.php';
require __DIR__.'/app/Http/Api.php';
header('Cache-Control: no-store, no-cache, must-revalidate');
require __DIR__.'/app/Views/app.php';
