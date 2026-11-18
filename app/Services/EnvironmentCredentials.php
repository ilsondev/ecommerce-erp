<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;

class EnvironmentCredentials
{
    /** @param array<string, string> $values */
    public function update(array $values): void
    {
        $allowed = ['MERCADO_LIVRE_OAUTH_CALLBACK_URL', 'MERCADO_LIVRE_REFERENCE_CONNECTION_ID'];
        $path = app()->environmentFilePath();
        $contents = File::get($path);
        foreach ($values as $key => $value) {
            if (! in_array($key, $allowed, true) || preg_match('/[\r\n"]/', $value)) {
                throw new InvalidArgumentException('Configuração de autorização inválida.');
            }
            $line = $key.'="'.$value.'"';
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $contents = preg_match($pattern, $contents) ? preg_replace_callback($pattern, fn () => $line, $contents) : rtrim($contents)."\n".$line."\n";
        }
        File::replace($path, $contents);
    }
}
