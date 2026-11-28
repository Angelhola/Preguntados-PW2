<?php

namespace app\model;

class SugerenciaModel
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function getCategorias()
    {
        return $this->database->queryAll("SELECT id, nombre FROM categoria ORDER BY nombre");
    }

    public function existeCategoria(int $id): bool
    {
        return $this->database->queryOne("SELECT id FROM categoria WHERE id = $id") !== null;
    }

    public function contarHoy(int $usuarioId): int
    {
        $f = $this->database->queryOne(
            "SELECT COUNT(*) AS total FROM pregunta
             WHERE creador_id = $usuarioId AND fecha_creacion > NOW() - INTERVAL 1 DAY"
        );
        return (int)$f['total'];
    }

    // Devuelve false si ya existe una pregunta con ese texto
    public function crear(int $usuarioId, string $texto, string $op1, string $op2, string $op3, string $correcta, int $categoriaId): bool
    {
        $filas = $this->database->executePrepared(
            "INSERT INTO pregunta (texto, opcion_1, opcion_2, opcion_3, opcion_correcta, estado, creador_id, categoria_id)
             SELECT ?, ?, ?, ?, ?, 'pendiente', ?, ?
             FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM pregunta WHERE LOWER(texto) = LOWER(?))",
            [$texto, $op1, $op2, $op3, $correcta, $usuarioId, $categoriaId, $texto]
        );
        return $filas > 0;
    }

    public function getMias(int $usuarioId)
    {
        return $this->database->queryAll(
            "SELECT p.texto, p.estado, c.nombre AS categoria
             FROM pregunta p
             LEFT JOIN categoria c ON c.id = p.categoria_id
             WHERE p.creador_id = $usuarioId
             ORDER BY p.id DESC LIMIT 20"
        );
    }
}
