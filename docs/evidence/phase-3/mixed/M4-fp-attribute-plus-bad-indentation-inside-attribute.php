<?php

declare(strict_types=1);

$a = new
    #[Marker(
      name: 'value',
    )]
    class {
        public int $value = 1;
    };
