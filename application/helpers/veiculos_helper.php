<?php

/**
 * Regras do cadastro de veículos (Mecanica, etapa 1), fora do controller para
 * serem testadas: o que vai para o banco, o que a tela mostra e como a placa
 * e a km são lidas.
 */
if (! defined('VEICULO_COMBUSTIVEIS')) {
    define('VEICULO_COMBUSTIVEIS', ['Flex', 'Gasolina', 'Etanol', 'Diesel', 'GNV', 'Elétrico', 'Híbrido']);
}

if (! defined('VEICULO_CAMPOS')) {
    // Campos do formulário, na ordem da tela.
    define('VEICULO_CAMPOS', ['placa', 'marca', 'modelo', 'ano', 'cor', 'combustivel', 'km', 'observacoes']);
}

if (! defined('VEICULO_KM_MAXIMA')) {
    define('VEICULO_KM_MAXIMA', 9999999);
}

if (! function_exists('veiculoPlaca')) {
    /**
     * Placa sem pontuação e em maiúsculas, se for válida: o modelo antigo
     * (ABC1234) ou o Mercosul (ABC1D23). Inválida ou vazia devolve null.
     */
    function veiculoPlaca($placa): ?string
    {
        $limpa = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', is_scalar($placa) ? (string) $placa : ''));

        return preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $limpa) === 1 ? $limpa : null;
    }
}

if (! function_exists('veiculoPlacaExibicao')) {
    /** Placa como se escreve: ABC-1234 no modelo antigo, ABC1D23 no Mercosul. */
    function veiculoPlacaExibicao($placa): string
    {
        $limpa = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', is_scalar($placa) ? (string) $placa : ''));

        return preg_match('/^[A-Z]{3}[0-9]{4}$/', $limpa) === 1 ? substr($limpa, 0, 3) . '-' . substr($limpa, 3) : $limpa;
    }
}

if (! function_exists('veiculoKm')) {
    /**
     * Km digitada ("45.000", "45000", "45 000") como inteiro. Vazio devolve
     * null; inválida ou acima do limite devolve false.
     *
     * @return int|null|false
     */
    function veiculoKm($km)
    {
        $texto = trim((string) preg_replace('/[\s.]/', '', is_scalar($km) ? (string) $km : ''));
        if ($texto === '') {
            return null;
        }
        if (! ctype_digit($texto) || (int) $texto > VEICULO_KM_MAXIMA) {
            return false;
        }

        return (int) $texto;
    }
}

if (! function_exists('veiculoKmExibicao')) {
    /** Km com separador de milhar ("45.000 km"), ou '' sem km. */
    function veiculoKmExibicao($km): string
    {
        return $km === null || $km === '' ? '' : number_format((int) $km, 0, ',', '.') . ' km';
    }
}

if (! function_exists('veiculoDescricao')) {
    /** "Fiat Uno 2015/2016 · Prata": marca, modelo, ano e cor do que houver. */
    function veiculoDescricao(object $veiculo): string
    {
        $nome = trim(implode(' ', array_filter([
            trim((string) ($veiculo->marca ?? '')),
            trim((string) ($veiculo->modelo ?? '')),
            trim((string) ($veiculo->ano ?? '')),
        ])));

        return implode(' · ', array_filter([$nome, trim((string) ($veiculo->cor ?? ''))]));
    }
}

if (! function_exists('veiculoRotulo')) {
    /** "ABC1D23 · Fiat Uno 2016 · Prata", para listas e seleção. */
    function veiculoRotulo(object $veiculo): string
    {
        return implode(' · ', array_filter([veiculoPlacaExibicao($veiculo->placa ?? ''), veiculoDescricao($veiculo)]));
    }
}

if (! function_exists('veiculoDadosDoFormulario')) {
    /**
     * Confere o POST do formulário de veículo (o completo e o do modal da OS)
     * e devolve os dados da tabela veiculos. Só lê os campos do formulário;
     * clientes_id e datas ficam com o controller.
     *
     * @param  mixed  $post  $this->input->post()
     * @return array{0: array<string, mixed>, 1: array<string, string>}  [dados, erros por campo]
     */
    function veiculoDadosDoFormulario($post): array
    {
        $post = is_array($post) ? $post : [];
        $texto = static fn (string $campo, int $limite): string => mb_substr(is_scalar($post[$campo] ?? null) ? trim((string) $post[$campo]) : '', 0, $limite, 'UTF-8');
        $erros = [];

        $placa = veiculoPlaca($texto('placa', 20));
        if ($texto('placa', 20) === '') {
            $erros['placa'] = 'Informe a placa.';
        } elseif ($placa === null) {
            $erros['placa'] = 'Placa inválida. Use o formato ABC-1234 ou ABC1D23.';
        }

        $ano = (string) preg_replace('/\s+/', '', $texto('ano', 20));
        if ($ano !== '' && preg_match('/^(19|20)\d{2}(\/(19|20)\d{2})?$/', $ano) !== 1) {
            $erros['ano'] = 'Informe o ano como 2020 ou 2019/2020.';
        }

        $combustivel = $texto('combustivel', 20);
        if ($combustivel !== '' && ! in_array($combustivel, VEICULO_COMBUSTIVEIS, true)) {
            $erros['combustivel'] = 'Escolha um combustível da lista.';
        }

        $km = veiculoKm($post['km'] ?? null);
        if ($km === false) {
            $erros['km'] = 'Informe a quilometragem só com números.';
        }

        $vazio = static fn (string $valor): ?string => $valor === '' ? null : $valor;

        $dados = [
            'placa' => $placa ?? '',
            'marca' => $vazio($texto('marca', 50)),
            'modelo' => $vazio($texto('modelo', 80)),
            'ano' => $vazio($ano),
            'cor' => $vazio($texto('cor', 30)),
            'combustivel' => $vazio($combustivel),
            'km' => $km === false ? null : $km,
            'observacoes' => $vazio($texto('observacoes', 2000)),
        ];

        return [$dados, $erros];
    }
}

if (! function_exists('veiculoValoresDoFormulario')) {
    /**
     * Valores dos campos na tela: o POST quando volta com erro, senão o
     * veículo em edição, senão vazio.
     *
     * @param  mixed  $post  $this->input->post(), ou null fora de um POST
     * @return array<string, string>
     */
    function veiculoValoresDoFormulario($post, ?object $veiculo): array
    {
        $valores = [];
        foreach (VEICULO_CAMPOS as $campo) {
            if (is_array($post)) {
                $valores[$campo] = is_scalar($post[$campo] ?? null) ? (string) $post[$campo] : '';
            } else {
                $valores[$campo] = $veiculo !== null ? (string) ($veiculo->{$campo} ?? '') : '';
            }
        }

        if (! is_array($post) && $veiculo !== null) {
            $valores['placa'] = veiculoPlacaExibicao($veiculo->placa);
        }

        return $valores;
    }
}

if (! function_exists('veiculoItemDeLista')) {
    /** Veículo no formato que o formulário da OS usa no select: {id, rotulo, km}. */
    function veiculoItemDeLista(object $veiculo): array
    {
        return [
            'id' => (string) $veiculo->id,
            'rotulo' => veiculoRotulo($veiculo),
            'km' => $veiculo->km === null ? '' : (string) $veiculo->km,
        ];
    }
}

if (! function_exists('veiculoDaOs')) {
    /**
     * O veículo de uma OS lida por Os_model::getById() (campos veiculo_*), ou
     * null se a OS não tem veículo.
     */
    function veiculoDaOs(object $os): ?object
    {
        if (empty($os->veiculo_placa)) {
            return null;
        }

        return (object) [
            'placa' => $os->veiculo_placa,
            'marca' => $os->veiculo_marca ?? null,
            'modelo' => $os->veiculo_modelo ?? null,
            'ano' => $os->veiculo_ano ?? null,
            'cor' => $os->veiculo_cor ?? null,
            'combustivel' => $os->veiculo_combustivel ?? null,
        ];
    }
}
