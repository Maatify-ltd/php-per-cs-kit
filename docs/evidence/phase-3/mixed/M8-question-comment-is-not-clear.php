<?php

declare(strict_types=1);

switch ($value) {
    case 1:
        echo 'First';
        // Does this fall through?
    case 2:
        echo 'Second';
        break;
}
