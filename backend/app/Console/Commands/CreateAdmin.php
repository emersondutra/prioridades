<?php

namespace App\Console\Commands;

use App\Models\PriorityStatus;
use App\Models\Team;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Cria o primeiro usuário administrador e a equipe inicial.';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->error('Já existe um usuário. Use a gestão de equipe pela API para adicionar membros.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nome do administrador'));
        $email = trim((string) $this->ask('E-mail'));
        $teamName = trim((string) $this->ask('Nome da equipe'));
        $password = (string) $this->secret('Senha (mínimo 12 caracteres)');
        $confirmed = (string) $this->secret('Confirme a senha');

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $teamName === '') {
            $this->error('Informe nome, e-mail válido e nome da equipe.');

            return self::FAILURE;
        }
        if (strlen($password) < 12 || ! hash_equals($password, $confirmed)) {
            $this->error('As senhas precisam coincidir e ter pelo menos 12 caracteres.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $teamName, $password): void {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
            $team = Team::create(['name' => $teamName]);
            $team->users()->attach($user, ['role' => 'owner']);
            foreach ([
                ['name' => 'Aguardando', 'slug' => 'aguardando', 'is_closed' => false, 'sort_order' => 1],
                ['name' => 'Em andamento', 'slug' => 'em-andamento', 'is_closed' => false, 'sort_order' => 2],
                ['name' => 'Concluído', 'slug' => 'concluido', 'is_closed' => true, 'sort_order' => 3],
                ['name' => 'Cancelado', 'slug' => 'cancelado', 'is_closed' => true, 'sort_order' => 4],
            ] as $status) {
                PriorityStatus::create(['team_id' => $team->id] + $status);
            }
        });

        $this->info('Administrador e equipe inicial criados. Mantenha a senha em local seguro.');

        return self::SUCCESS;
    }
}

