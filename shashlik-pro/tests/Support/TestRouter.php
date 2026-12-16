<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Router;

final class TestRouter
{
    public static function build(): Router
    {
        $router = new Router();
        (require SHP_ROOT . '/routes/web.php')($router);
        (require SHP_ROOT . '/routes/api.php')($router);
        return $router;
    }
}
