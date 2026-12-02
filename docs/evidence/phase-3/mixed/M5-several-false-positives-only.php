<?php

declare(strict_types=1);

$a = new
    #[Marker(
        name: 'value',
    )]
    class {
        public int $value = 1;
    };
function combine(
    #[Load(context: 'foo')]
    string $foo,

    #[LoadProxy(context: 'bar')]
    string $bar,
): string {
    return $foo . $bar;
}
switch ($value) {
    case 1:
        echo 'First';
        // Deliberate fall-through
    case 2:
        echo 'Second';
        break;
}
