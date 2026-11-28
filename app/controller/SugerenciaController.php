<?php

namespace app\controller;

use Redirect;
use Request;

class SugerenciaController
{
    private const LIMITE_DIARIO = 3;
    private $model;
    private $render;

    public function __construct($model, $render)
    {
        $this->model = $model;
        $this->render = $render;
    }

    public function show()
    {
        if (!isset($_SESSION['usuario_id'])) {
            Redirect::to('login/show');
            return;
        }
        $usuarioId = (int)$_SESSION['usuario_id'];

        $restantes = max(0, self::LIMITE_DIARIO - $this->model->contarHoy($usuarioId));

        $mias = $this->model->getMias($usuarioId);
        foreach ($mias as &$s) {
            $s['enRevision'] = $s['estado'] === 'pendiente';
            $s['aprobada'] = $s['estado'] === 'activa';
            $s['desaprobada'] = $s['estado'] === 'dada_de_baja';
        }
        unset($s);

        $mensajes = [
            'campos' => 'REVISÁ LOS CAMPOS: NO PUEDEN ESTAR VACÍOS NI REPETIDOS',
            'limite' => 'LLEGASTE AL LÍMITE DE SUGERENCIAS DE HOY',
            'repetida' => 'ESA PREGUNTA YA EXISTE',
        ];

        $data = [
            "usuario" => $_SESSION['usuario'],
            "categorias" => $this->model->getCategorias(),
            "restantes" => $restantes,
            "puedeSugerir" => $restantes > 0,
            "mias" => $mias,
            "haySugerencias" => !empty($mias),
            "ok" => Request::get('ok'),
            "mensajeError" => $mensajes[Request::get('error', '')] ?? null,
        ];
        $this->render->renderizaArcade("sugerencia", $data);
    }

    public function enviar()
    {
        if (!isset($_SESSION['usuario_id'])) {
            Redirect::to('login/show');
            return;
        }
        $usuarioId = (int)$_SESSION['usuario_id'];

        if ($this->model->contarHoy($usuarioId) >= self::LIMITE_DIARIO) {
            Redirect::to('sugerencia/show?error=limite');
            return;
        }

        $texto = trim((string)Request::post('texto', ''));
        $op1 = trim((string)Request::post('opcion_1', ''));
        $op2 = trim((string)Request::post('opcion_2', ''));
        $op3 = trim((string)Request::post('opcion_3', ''));
        $correcta = trim((string)Request::post('opcion_correcta', ''));
        $categoriaId = (int)Request::post('categoria_id', 0);

        $opciones = [$op1, $op2, $op3, $correcta];
        $hayRepetidas = count(array_unique(array_map('mb_strtolower', $opciones))) < 4;
        $muyLargas = mb_strlen($texto) > 500 || max(array_map('mb_strlen', $opciones)) > 255;

        if ($texto === '' || in_array('', $opciones, true) || $hayRepetidas || $muyLargas
            || !$this->model->existeCategoria($categoriaId)) {
            Redirect::to('sugerencia/show?error=campos');
            return;
        }

        if (!$this->model->crear($usuarioId, $texto, $op1, $op2, $op3, $correcta, $categoriaId)) {
            Redirect::to('sugerencia/show?error=repetida');
            return;
        }
        Redirect::to('sugerencia/show?ok=1');
    }
}