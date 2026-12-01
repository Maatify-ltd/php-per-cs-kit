<?php

declare(strict_types=1);

switch ($value) {
    case 1:
        // Deliberate fall-through
        echo 'First';
    case 2:
        echo 'Second';
        break;
}
