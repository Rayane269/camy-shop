<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fournisseur extends Model
{
    protected $fillable = ['nom', 'pays', 'contact', 'telephone', 'email', 'adresse', 'devise', 'notes'];
}
