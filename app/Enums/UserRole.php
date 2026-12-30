<?php

namespace App\Enums;

enum UserRole: string
{
    case Employee = 'employee';
    case Hr = 'hr';
    case Owner = 'owner';
}
