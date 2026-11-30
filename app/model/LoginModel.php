<?php

namespace app\model;
class LoginModel
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function autenticar($usuario, $password)
    {
        $passwordHash = md5($password);
        $sql = "SELECT id, usuario,rol FROM usuario WHERE usuario = '$usuario' AND password = '$passwordHash' AND verificado = 1";
        return $this->database->queryOne($sql);
    }

    public function existeUsuario($usuario, $email)
    {$sql = "SELECT id FROM usuario WHERE usuario = '$usuario' OR email = '$email'";
        $resultado = $this->database->queryOne($sql);

        return $resultado !== null && $resultado !== false;
    }

    public function registrar($usuario, $email, $password, $nombreCompleto, $anio, $genero, $foto, $ciudad, $pais, $region, $token)
    {
        $passwordHash = md5($password);
        $sql = "INSERT INTO usuario (usuario, email, password, nombre_completo, anio_nacimiento, genero, foto_perfil, ciudad, pais, region, token_verificacion)
            VALUES ('$usuario', '$email', '$passwordHash', '$nombreCompleto', $anio, '$genero', '$foto', '$ciudad', '$pais', '$region', '$token')";
        return $this->database->execute($sql);
    }

    public function verificar($token)
    {
        $sql = "UPDATE usuario SET verificado = 1, token_verificacion = NULL WHERE token_verificacion = '$token'";
        return $this->database->execute($sql);
    }
    public function getUsuarioByUsername($usuario)
{
    $sql = "SELECT * FROM usuario WHERE usuario = '$usuario'";
    return $this->database->queryOne($sql);
}
    public function contarPartidas($idUsuario)
    {
        $idUsuario = (int) $idUsuario;
        $fila = $this->database->queryOne(
            "SELECT COUNT(*) AS total FROM partida WHERE usuario_id = $idUsuario"
        );
        return (int) ($fila['total'] ?? 0);
    }
    public function getPorcentajeAciertos(int $usuarioId): float
    {
        $id = (int) $usuarioId;
        $fila = $this->database->queryOne(
            "SELECT
            COUNT(rp.id) AS total_respuestas,
            COALESCE(SUM(rp.es_correcta), 0) AS aciertos
         FROM respuesta_partida rp
         JOIN partida p ON p.id = rp.partida_id
         WHERE p.usuario_id= $id"
        );

        $total = (int) ($fila['total_respuestas'] ?? 0);
        $aciertos = (int) ($fila['aciertos'] ?? 0);

        if ($total === 0) {
            return 0;
        }

        return round(($aciertos / $total) * 100, 1);
    }
}
