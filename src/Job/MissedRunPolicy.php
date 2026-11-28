<?php

declare(strict_types=1);

namespace Headway\Job;

enum MissedRunPolicy: string
{
    case Skip = 'skip';
    case RunOnce = 'run_once';
    case RunAll = 'run_all';
}
