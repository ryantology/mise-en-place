<?php

namespace App\Enums;

enum PrintJobSection: string
{
    case ShoppingList = 'shopping_list';
    case MiseEnPlace = 'mise_en_place';
    case CookingSteps = 'cooking_steps';
    case All = 'all';
}
