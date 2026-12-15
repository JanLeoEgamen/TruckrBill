<?php

namespace App\Support;

// Master Data -> Truckers -> Import (App\Support\ListImport).
class TruckerImport extends ListImport
{
    protected const TYPE = 'truckers';

    public const NOUN = ['trucker', 'truckers'];
}
