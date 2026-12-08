<?php

namespace App\Enums;

enum UserClassification: string
{
    case Human = 'human';
    case NonHuman = 'non_human';
    case Newsletter = 'newsletter';
    case Spam = 'spam';
}
