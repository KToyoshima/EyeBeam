<?php

namespace EyeBeam\Tests\Fixtures\Library;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PrintLabel implements ShouldQueue
{
    use Queueable;

    public function handle(): void {}
}
