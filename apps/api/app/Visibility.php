<?php

namespace App;

enum Visibility: string
{
    case Public = 'public';
    case Friends = 'friends';
    case CloseFriends = 'close_friends';
    case Private = 'private';
}
