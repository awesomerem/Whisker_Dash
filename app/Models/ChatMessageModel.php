<?php

namespace App\Models;


class ChatMessageModel extends \CodeIgniter\Model
{
    protected $table         = 'chat_messages';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','user_id','display_name','badge','body','hidden','hidden_by','hidden_at','created_at'];
}
