<?php

declare(strict_types=1);

namespace App\Enums;

enum ReuseIntention: string {
    case INTENDED = 'intended';
    case NOT_READY = 'not_ready';
    case NOT_INTENDED = 'not_intended';
    case NOT_SURE = 'not_sure';
}
