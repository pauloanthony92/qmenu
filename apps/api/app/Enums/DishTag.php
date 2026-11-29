<?php

namespace App\Enums;

enum DishTag: string
{
    case Chef = 'chef';
    case House = 'house';
    case Vegetarian = 'vegetarian';
    case Spicy = 'spicy';
    case New = 'new';
}
