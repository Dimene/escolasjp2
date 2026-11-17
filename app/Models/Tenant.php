<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    use HasFactory;

    protected $connection = 'mysql';

    protected $table = 'tenants';

    protected $fillable = [
        'name',
        'subdomain',
        'bancoDados',
    ];

    public $timestamps = false;
}
