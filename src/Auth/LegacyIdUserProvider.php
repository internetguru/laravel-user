<?php

namespace InternetGuru\LaravelUser\Auth;

use Illuminate\Auth\EloquentUserProvider;

class LegacyIdUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        $id = LegacyUserId::resolve($identifier);

        return $id === null ? null : parent::retrieveById($id);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        $id = LegacyUserId::resolve($identifier);

        return $id === null ? null : parent::retrieveByToken($id, $token);
    }
}
