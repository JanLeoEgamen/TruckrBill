<?php

namespace App\Support;

// Master Data -> Trucks -> Import (App\Support\ListImport).
class TruckImport extends ListImport
{
    protected const TYPE = 'trucks';

    public const NOUN = ['truck', 'trucks'];
}
