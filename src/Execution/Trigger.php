<?php

declare(strict_types=1);

namespace Headway\Execution;

enum Trigger: string
{
    case Schedule = 'schedule';
    case Manual = 'manual';
    case CatchUp = 'catch_up';
}
