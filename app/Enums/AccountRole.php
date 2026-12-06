<?php

namespace App\Enums;

enum AccountRole: string
{
    case Owner = 'owner';
    case Instructor = 'instructor';
    case Student = 'student';
}
