<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CreateStaffAdmin extends Command
{
    protected $signature = 'wms:create-admin {email} {--name=系统管理员}';

    protected $description = '创建新的后台管理员，密码通过隐藏输入提供';

    public function handle(): int
    {
        $email = $this->argument('email');
        $name = $this->option('name');
        $password = $this->secret('密码（至少 10 位）');
        $validator = Validator::make(compact('email', 'name', 'password'), [
            'email' => 'required|email|max:255|unique:users,email', 'name' => 'required|max:100',
            'password' => 'required|string|min:10|max:72',
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        $user = new User(compact('name', 'email', 'password'));
        $user->is_admin = true;
        $user->save();
        $this->info('管理员已创建');

        return self::SUCCESS;
    }
}
