<?php

namespace App\Auth;

use Illuminate\Auth\Passwords\PasswordBrokerManager;

class ResetCodeManager extends PasswordBrokerManager
{
    protected function createTokenRepository(array $config)
    {
        return new ResetCodeRepository(
            $this->app['db']->connection($config['connection'] ?? null),
            $this->app['hash'],
            $config['table'],
            $this->app['config']['app.key'],
            ($config['expire'] ?? 15) * 60,
            $config['throttle'] ?? 0,
        );
    }
}
