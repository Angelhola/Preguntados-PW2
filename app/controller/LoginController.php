<?php

namespace app\controller;

use Redirect;
use Request;
use Mailer;

require_once __DIR__ . '/../../helper/Mailer.php';

class LoginController
{
    private $model;

    private $render;

    public function __construct($model, $render)
    {
        $this->model = $model;
        $this->render = $render;
    }

    public function login()
    {
        $usuario = $this->model->autenticar(Request::post('usuario'), Request::post('password'));

        if ($usuario === null) {
            Redirect::to('login/show?login_error=1');
        }

        session_regenerate_id(true);
        $_SESSION['usuario_id'] = $usuario['id'];
        $_SESSION['usuario'] = $usuario['usuario'];
        $_SESSION['rol'] = $usuario['rol'] ?? 'jugador';
        if ($_SESSION['rol'] === 'administrador') {
        Redirect::to('admin/panel');
    } elseif ($_SESSION['rol'] === 'editor') {
    Redirect::to('editor/panel');
    } else {
        Redirect::to('evento/home');
    }
    }
    public function inicio()
    {
        if (isset($_SESSION['usuario_id'])) { $this->cerrarSesion(); }
        $this->render->renderizaArcade("inicio", []);
    }

    public function show()
    {$this->render->renderizaArcade("login", [
        'error'   => Request::get('login_error') !== null ? 'Usuario, contraseña incorrectos o cuenta sin verificar' : '',
        'mensaje' => Request::get('registrado') !== null ? 'Revisá tu mail para activar la cuenta' : ''
    ]);
    }

    public function register()
    {
        $this->render->renderizaArcade("register", [ 'error'=> Request::get('error','')]);
    }

    public function registrar()
    {
        $usuario = Request::post('usuario');
        $email = Request::post('email');
        $password = Request::post('password');
        $passwordRepetida = Request::post('passwordRepetida', '');
        $anio = Request::post('anioNacimiento', '');
        $nombreCompleto = Request::post('nombreCompleto');
        $genero = Request::post('genero');
        $pais = Request::post('pais');
        $ciudad = Request::post('ciudad');
        $region = Request::post('region');

        $error = null;
        $dominioEmail = substr(strrchr($email, "@"), 1);
        if ($usuario === '' || $email === '' || $password === '' || $nombreCompleto === '') {
            $error = 'Completá todos los campos obligatorios';
        } elseif ($password !== $passwordRepetida) {
            $error = 'Las contraseñas no coinciden';
        } elseif (!ctype_digit($anio) || $anio < 1900 || $anio > date('Y')) {
            $error = 'El año de nacimiento no es válido';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'El email no es válido';
        }  elseif (!checkdnsrr($dominioEmail, "MX") && !checkdnsrr($dominioEmail, "A")) {
            $error = 'El dominio del email no existe o no puede recibir correos';
        }elseif ($ciudad === '' || $pais === '') {
            $error = 'Elegí tu ciudad de la lista de sugerencias';
        } elseif ($this->model->existeUsuario($usuario, $email)) {
            $error = 'El usuario o el email ya están registrados';
        }

        if ($error !== null) {
            Redirect::to('login/register?error=' . urlencode($error));
        }

        $foto = null;
        if (isset($_FILES['fotoPerfil']) && $_FILES['fotoPerfil']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['fotoPerfil']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $foto = uniqid('perfil_') . '.' . $ext;
                move_uploaded_file($_FILES['fotoPerfil']['tmp_name'], 'public/img/perfiles/' . $foto);
            }
        }
        $token = bin2hex(random_bytes(16));

        $this->model->registrar($usuario, $email, $password, $nombreCompleto,$anio, $genero,  $foto, $ciudad,$pais, $region,$token);
        Mailer::enviarVerificacion($email, $nombreCompleto, $token);
        Redirect::to('login/show?registrado=1');
    }
    public function verificar()
    {
        $token = Request::get('token', '');
        $ok = $token !== '' && $this->model->verificar($token) > 0;

        $this->render->renderizaArcade("login", [
            'mensaje' => $ok ? 'Cuenta activada, ya podés iniciar sesión' : '',
            'error'   => $ok ? '' : 'El link es inválido o ya fue usado'
        ]);
    }

    public function home()
    {
        $data = [];
        $this->render->renderiza("home", $data);
    }

    private function cerrarSesion()
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function logout()
    {
        $this->cerrarSesion();
        Redirect::to('login/show');
    }


        public function perfil()
    {
        $nombreUsuario = $_SESSION['usuario'] ?? null;

        $usuarioData = $this->model->getUsuarioByUsername($nombreUsuario);
        $emailAMostrar = !empty($usuarioData['email']) ? $usuarioData['email'] : 'pendiente@mail.com';
        $data = [];
        $data["usuario"] = $_SESSION['usuario'] ?? null;
        $data["email"] = $emailAMostrar;
        $data["verificado"] = $usuarioData['verificado'] ?? 0; //para que el botón de verificar sepa si mostrarse o no
        $data["logros"] = [
            ["nombre" => "Primera partida", "icono" => "★", "estado" => "desbloqueado"],
            ["nombre" => "10 aciertos seguidos", "icono" => "🔥", "estado" => "bloqueado"],
            ["nombre" => "Ranking top 10", "icono" => "👑", "estado" => "bloqueado"],
        ];
        $data["region"] = $usuarioData['region'] ?? '';
        $data["ciudad"] = $usuarioData['ciudad'] ?? '';
        $data["pais"]   = $usuarioData['pais'] ?? '';
        $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
        $data["partidas"] = $this->model->contarPartidas($_SESSION['usuario_id']);
        $data["porcentaje_aciertos"] = $this->model->getPorcentajeAciertos($usuarioId);

        $config = parse_ini_file(__DIR__ . '/../../config/config.ini');
        $base = rtrim($config['base_url'] ?? '', '/');
        $data["foto_perfil"] = !empty($usuarioData['foto_perfil'])
            ? $base . "/public/img/perfiles/" . $usuarioData['foto_perfil']
            : null;
        $data["urlPerfil"] = $base . "/login/publico?usuario=" . urlencode($nombreUsuario);

        $this->render->renderizaArcade("perfil", $data);
    }



    public function publico()
    {
        $nombre = Request::get('usuario', '');
        $usuarioData = $nombre !== '' ? $this->model->getUsuarioByUsername($nombre) : null;

        if ($usuarioData === null) {
            Redirect::to('login/show');
            return;
        }

        $data = [
            "usuario" => $usuarioData['usuario'],
            "logros"  => [
                ["nombre" => "Primera partida", "icono" => "★", "estado" => "desbloqueado"],
                ["nombre" => "10 aciertos seguidos", "icono" => "🔥", "estado" => "bloqueado"],
                ["nombre" => "Ranking top 10", "icono" => "👑", "estado" => "bloqueado"],
            ],
        ];
        $data["partidas"] = $this->model->contarPartidas($usuarioData['id']);
        $data["porcentaje_aciertos"] = $this->model->getPorcentajeAciertos((int) $usuarioData['id']);
        $config = parse_ini_file(__DIR__ . '/../../config/config.ini');
        $base = rtrim($config['base_url'] ?? '', '/');

        $data["foto_perfil"] = !empty($usuarioData['foto_perfil'])
            ? $base . "/public/img/perfiles/" . $usuarioData['foto_perfil']
            : null;
        $this->render->renderizaArcade("perfilPublico", $data);
    }
    public function verificarDisponibilidad()
    {
        header('Content-Type: application/json');

        $campo = $_GET['campo'] ?? '';
        $valor = $_GET['valor'] ?? '';

        if ($campo !== 'usuario' || empty($valor)) {
            echo json_encode(['existe' => false]);
            exit;
        }

        $existe = $this->model->getUsuarioByUsername($valor) !== null;

        echo json_encode(['existe' => $existe]);
        exit;
    }


    public function game()
    {
        $data = [];
        $this->render->renderizaArcade("game", $data);
    }

    public function ranking()
    {
        $data = [];
        $this->render->renderizaArcade("ranking", $data);
    }

    public function tienda() {
        $data = [];
        $this->render->renderizaArcade("tienda", $data);
    }
}
