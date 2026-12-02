<?php

declare(strict_types=1);

switch ($value) {
    case 1:
        echo 'First';
        // Deliberate fall-through
    case 2:
        echo 'Second';
    case 3:
        echo 'Third';
        break;
}
