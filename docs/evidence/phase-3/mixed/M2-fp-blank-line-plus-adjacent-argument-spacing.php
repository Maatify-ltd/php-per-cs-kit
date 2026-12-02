<?php

declare(strict_types=1);

function combine(
    #[Load(context: 'foo')]
    string $foo,

    #[LoadProxy(context: 'bar')]
    string $bar,
): string {
    return helper($foo ,$bar);
}
