<?php

declare(strict_types=1);

namespace Headway\Job;

enum OverlapPolicy: string
{
    case Skip = 'skip';
    case Wait = 'wait';
    case Allow = 'allow';
}
