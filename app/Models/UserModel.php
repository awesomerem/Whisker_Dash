<?php

namespace App\Models;


class UserModel extends \CodeIgniter\Model
{
    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','email','password_hash','display_name','role','status','email_verified_at','verify_token','age_confirmed_at','leaderboard_optout','chat_muted_until','chat_banned','created_at','last_login_at'];
}
