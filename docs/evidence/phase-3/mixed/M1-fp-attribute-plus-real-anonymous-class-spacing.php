<?php

declare(strict_types=1);

$a = new
    #[Marker(
        name: 'value',
    )]
    class {
        public int $value = 1;
    };
$b = new class(10) extends Base {
    public int $value = 2;
};
