<?php

declare(strict_types=1);

function f(
    #[Load]
    string $a,
    int $b,
): void {
    echo 1;
}
