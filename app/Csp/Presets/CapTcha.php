<?php

namespace App\Csp\Presets;

use Spatie\Csp\Directive;
use Spatie\Csp\Keyword;
use Spatie\Csp\Policy;
use Spatie\Csp\Preset;

class CapTcha implements Preset
{
    public function configure(Policy $policy): void
    {

        $policy->add(Directive::SCRIPT, Keyword::UNSAFE_WEB_ASSEMBLY_EXECUTION);
        $policy->add(Directive::WORKER, 'blob:');

        $policy->add([Directive::CONNECT,  Directive::SCRIPT, Directive::STYLE], [
            config('cap.url'),
        ]);
    }
}
