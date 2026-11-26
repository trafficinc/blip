<?php

//Blip

spl_autoload_register(
    function ($className)
    {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', $className) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
);
