<?php

namespace App\Enums;

enum JobType: string
{
    case Breakdown = 'Breakdown';
    case ScheduledMaintenance = 'Scheduled Maintenance';
    case Install = 'Install';
    case Repair = 'Repair';
}
