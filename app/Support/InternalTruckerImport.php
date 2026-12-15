<?php

namespace App\Support;

// Master Data -> Internal truckers -> Import (App\Support\ListImport).
class InternalTruckerImport extends ListImport
{
    protected const TYPE = 'internal-truckers';

    public const NOUN = ['internal trucker', 'internal truckers'];
}
