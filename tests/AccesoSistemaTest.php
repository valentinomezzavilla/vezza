<?php
declare(strict_types=1);

final class AccesoSistemaTest extends DbTestCase
{
    private int $cliente;
    private int $usuario;
    private array $sistema;

    protected function setUp(): void
    {
        parent::setUp();
        env_set('PORTAL_URL', 'https://portal.test');
        $this->cliente = $this->crearCliente('Pescadería Valle Viejo');
        $this->usuario = $this->crearUsuarioCliente($this->cliente, 'ana@sol.com', 'secreta1');
        $this->sistema = sistemas_create(['cliente_id' => $this->cliente, 'nombre' => 'Sistema de gestión']);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        env_set('PORTAL_URL', null);
        parent::tearDown();
    }

    /** Llama al endpoint como lo hace un sistema: POST con Authorization: Bearer. */
    private function pedir(?string $token, string $metodo = 'POST'): array
    {
        $_SERVER['REQUEST_METHOD'] = $metodo;
        if ($token === null) {
            unset($_SERVER['HTTP_AUTHORIZATION']);
        } else {
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        ob_start();
        sistema_api_run('acceso');
        $salida = (string)ob_get_clean();
        return [Http::$ultimoStatus, json_decode($salida, true)];
    }

    /** Pide el link y devuelve su token en claro. */
    private function tokenNuevo(?array $sistema = null): string
    {
        [$status, $cuerpo] = $this->pedir(($sistema ?? $this->sistema)['token']);
        $this->assertSame(200, $status);
        parse_str((string)parse_url($cuerpo['data']['url'], PHP_URL_QUERY), $query);
        return $query['t'];
    }

    private function accesos(): int
    {
        return (int)q_val('SELECT COUNT(*) FROM accesos_sistema');
    }

    // ---- pedir el link ----

    public function test_devuelve_la_url_con_un_token_y_guarda_solo_el_hash(): void
    {
        [$status, $cuerpo] = $this->pedir($this->sistema['token']);
        $this->assertSame(200, $status);
        $url = $cuerpo['data']['url'];
        $this->assertStringStartsWith('https://portal.test/clientes/entrar?t=', $url);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $query['t']);

        $fila = q_one('SELECT * FROM accesos_sistema');
        $this->assertSame(hash('sha256', $query['t']), $fila['token_hash']);
        $this->assertSame($this->sistema['id'], (int)$fila['sistema_id']);
        $this->assertNull($fila['usado_en']);
        $this->assertStringNotContainsString($query['t'], json_encode($fila));
    }

    public function test_el_link_vence_a_los_10_minutos(): void
    {
        $this->tokenNuevo();
        $segundos = (int)q_val('SELECT TIMESTAMPDIFF(SECOND, NOW(), expira_en) FROM accesos_sistema');
        $this->assertGreaterThan(595, $segundos);
        $this->assertLessThanOrEqual(600, $segundos);
    }

    public function test_solo_acepta_post_y_un_token_valido(): void
    {
        $this->assertSame(405, $this->pedir($this->sistema['token'], 'GET')[0]);
        $this->assertSame([401, ['error' => 'Token inválido']], $this->pedir(null));
        $this->assertSame(401, $this->pedir('vz_' . str_repeat('0', 48))[0]);
        $this->assertSame(401, $this->pedir("' OR 1=1 --")[0]);
        $this->assertSame(0, $this->accesos());
    }

    public function test_sin_acceso_invitado_o_desactivado_devuelve_el_portal_comun_sin_crear_nada(): void
    {
        $casos = [
            'sin acceso' => null,
            'invitado' => ['invitado@x.com', null, true],
            'desactivado' => ['off@x.com', 'secreta1', false],
        ];
        foreach ($casos as $nombre => $usuario) {
            $cliente = $this->crearCliente($nombre);
            if ($usuario !== null) {
                $this->crearUsuarioCliente($cliente, ...$usuario);
            }
            $s = sistemas_create(['cliente_id' => $cliente, 'nombre' => $nombre]);
            [$status, $cuerpo] = $this->pedir($s['token']);
            $this->assertSame(200, $status, $nombre);
            $this->assertSame('https://portal.test/clientes', $cuerpo['data']['url'], $nombre);
        }
        $this->assertSame(0, $this->accesos());
    }

    public function test_limite_de_pedidos_por_minuto_y_por_sistema(): void
    {
        for ($i = 0; $i < ACCESO_SISTEMA_MAX_POR_MINUTO; $i++) {
            $this->assertSame(200, $this->pedir($this->sistema['token'])[0]);
        }
        $this->assertSame(429, $this->pedir($this->sistema['token'])[0]);

        $otroCliente = $this->crearCliente('Otro');
        $this->crearUsuarioCliente($otroCliente, 'otro@x.com', 'secreta1');
        $otro = sistemas_create(['cliente_id' => $otroCliente, 'nombre' => 'Otro sistema']);
        $this->assertSame(200, $this->pedir($otro['token'])[0], 'El límite es por sistema');

        db()->exec('UPDATE accesos_sistema SET creado_en = NOW() - INTERVAL 2 MINUTE');
        $this->assertSame(200, $this->pedir($this->sistema['token'])[0], 'Pasado el minuto se puede pedir de nuevo');
    }

    public function test_pedir_borra_los_accesos_de_mas_de_30_dias(): void
    {
        $viejo = $this->tokenNuevo();
        db()->exec('UPDATE accesos_sistema SET creado_en = NOW() - INTERVAL 31 DAY');
        $reciente = $this->tokenNuevo();

        $this->assertSame(1, $this->accesos());
        $this->assertSame(hash('sha256', $reciente), q_val('SELECT token_hash FROM accesos_sistema'));
        $this->assertNotSame($viejo, $reciente);
    }

    public function test_borrar_el_sistema_borra_sus_accesos(): void
    {
        $this->tokenNuevo();
        sistemas_delete($this->sistema['id']);
        $this->assertSame(0, $this->accesos());
    }

    // ---- usar el link ----

    public function test_el_link_devuelve_el_usuario_del_cliente_del_sistema_y_queda_usado(): void
    {
        $token = $this->tokenNuevo();
        $u = acceso_sistema_consumir($token, '1.2.3.4');
        $this->assertSame($this->usuario, (int)$u['id']);

        $fila = q_one('SELECT * FROM accesos_sistema');
        $this->assertNotNull($fila['usado_en']);
        $this->assertSame('1.2.3.4', $fila['ip_uso']);
    }

    public function test_un_link_se_usa_una_sola_vez(): void
    {
        $token = $this->tokenNuevo();
        $this->assertNotNull(acceso_sistema_consumir($token, '1.2.3.4'));
        $this->assertNull(acceso_sistema_consumir($token, '1.2.3.4'));
    }

    public function test_un_link_vencido_no_sirve(): void
    {
        $token = $this->tokenNuevo();
        db()->exec('UPDATE accesos_sistema SET expira_en = NOW() - INTERVAL 1 SECOND');
        $this->assertNull(acceso_sistema_consumir($token, '1.2.3.4'));
        $this->assertNull(q_val('SELECT usado_en FROM accesos_sistema'));
    }

    public function test_un_token_inventado_o_mal_formado_no_sirve(): void
    {
        $this->tokenNuevo();
        foreach (['', 'abc', str_repeat('0', 64), str_repeat('G', 64), str_repeat('a', 63), str_repeat('a', 65), "' OR 1=1 --"] as $malo) {
            $this->assertNull(acceso_sistema_consumir($malo, '1.2.3.4'), $malo);
        }
    }

    public function test_cada_sistema_abre_solo_la_sesion_de_su_cliente(): void
    {
        $otroCliente = $this->crearCliente('Otro');
        $otroUsuario = $this->crearUsuarioCliente($otroCliente, 'otro@x.com', 'secreta1');
        $otro = sistemas_create(['cliente_id' => $otroCliente, 'nombre' => 'Otro sistema']);

        $this->assertSame($otroUsuario, (int)acceso_sistema_consumir($this->tokenNuevo($otro), '1.2.3.4')['id']);
        $this->assertSame($this->usuario, (int)acceso_sistema_consumir($this->tokenNuevo(), '1.2.3.4')['id']);
    }

    public function test_si_se_desactiva_el_acceso_entre_el_pedido_y_el_uso_no_entra(): void
    {
        $token = $this->tokenNuevo();
        crud_update('usuarios_cliente', $this->usuario, ['activo' => 0]);
        $this->assertNull(acceso_sistema_consumir($token, '1.2.3.4'));
    }

    public function test_generar_un_token_nuevo_corta_el_viejo_y_los_links_que_ya_pidio(): void
    {
        $pendiente = $this->tokenNuevo();
        $usado = $this->tokenNuevo();
        $this->assertNotNull(acceso_sistema_consumir($usado, '1.2.3.4'));

        $nuevo = sistema_token_generar($this->sistema['id'])['token'];
        $this->assertSame(401, $this->pedir($this->sistema['token'])[0]);
        $this->assertNull(acceso_sistema_consumir($pendiente, '1.2.3.4'));
        $this->assertSame(200, $this->pedir($nuevo)[0]);
    }

    // ---- la sesión ----

    public function test_abrir_la_sesion_deja_al_cliente_adentro_y_renueva_el_csrf(): void
    {
        $_SESSION['csrf'] = 'viejo';
        $u = acceso_sistema_consumir($this->tokenNuevo(), '1.2.3.4');
        cliente_sesion_abrir($u);

        $this->assertTrue(cliente_logged());
        $this->assertSame($this->cliente, require_cliente_api());
        $this->assertArrayNotHasKey('csrf', $_SESSION);
        $this->assertNotNull(q_val('SELECT ultimo_login FROM usuarios_cliente WHERE id = ?', [$this->usuario]));
    }

    public function test_la_sesion_abierta_desde_el_sistema_se_corta_si_el_cliente_cambia_su_contrasena(): void
    {
        cliente_sesion_abrir(acceso_sistema_consumir($this->tokenNuevo(), '1.2.3.4'));
        $this->assertSame($this->cliente, require_cliente_api());

        crud_update('usuarios_cliente', $this->usuario, ['password_hash' => cliente_hash_clave('otra-clave')]);
        $this->assertHttp(401, fn() => require_cliente_api());
    }
}
