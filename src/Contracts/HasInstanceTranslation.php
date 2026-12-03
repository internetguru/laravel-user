<?php

namespace InternetGuru\LaravelUser\Contracts;

/** A roles enum that names its roles as held in one instance, apart from their names in the whole application. */
interface HasInstanceTranslation
{
    public function instanceTranslation(): string;
}
