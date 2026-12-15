<?php

namespace App\Support;

// Master Data -> Drivers and crew -> Import (App\Support\ListImport).
class DriverImport extends ListImport
{
    protected const TYPE = 'drivers';

    public const NOUN = ['driver', 'drivers and crew'];
}
