<?php

declare(strict_types=1);

namespace Headway\Job;

enum JobSource: string
{
    case Code = 'code';
    case Product = 'product';
    case Screens = 'screens';
}
