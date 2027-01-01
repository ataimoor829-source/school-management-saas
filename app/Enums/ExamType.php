<?php

namespace App\Enums;

enum ExamType: string
{
    case MonthlyTest = 'monthly_test';
    case MidTerm = 'mid_term';
    case Final = 'final';
    case Other = 'other';
}
