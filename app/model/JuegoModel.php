<?php

namespace app\model;

class JuegoModel
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function sumarPuntaje(string $usuario, int $puntos)
    {
        $sql = "UPDATE usuario
                SET puntaje = COALESCE(puntaje, 0) + ?
                WHERE usuario = ?";

        return $this->database->executePrepared($sql, [$puntos, $usuario]);
    }

    public function getCategorias()
    {
        return $this->database->queryAll("SELECT id, nombre, color FROM categoria");
    }

    public function sortearCategoria()
    {
        $categorias = $this->getCategorias();
        return $categorias[array_rand($categorias)];
    }

    private function condicionNoVista(int $usuarioId): string
    {
        return "NOT EXISTS (
                    SELECT 1 FROM pregunta_respondida pr
                    WHERE pr.pregunta_id = p.id AND pr.usuario_id = $usuarioId
                )";
    }

    private function getFilasNoVistas(string $categoria, int $usuarioId)
    {
        $cat = addslashes($categoria);
        return $this->database->queryAll(
            "SELECT p.id, p.texto, p.opcion_1, p.opcion_2, p.opcion_3, p.opcion_correcta
             FROM pregunta p
             JOIN categoria c ON c.id = p.categoria_id
             WHERE p.estado = 'activa' AND c.nombre = '$cat'
               AND " . $this->condicionNoVista($usuarioId)
        );
    }

    public function reiniciarHistorialCategoria(string $categoria, int $usuarioId): void
    {
        $this->database->executePrepared(
            "DELETE pr FROM pregunta_respondida pr
             JOIN pregunta p ON p.id = pr.pregunta_id
             JOIN categoria c ON c.id = p.categoria_id
             WHERE pr.usuario_id = ? AND c.nombre = ?",
            [$usuarioId, $categoria]
        );
    }

    public function marcarComoVista(int $usuarioId, int $preguntaId): void
    {
        $this->database->executePrepared(
            "INSERT IGNORE INTO pregunta_respondida (usuario_id, pregunta_id) VALUES (?, ?)",
            [$usuarioId, $preguntaId]
        );
    }
    public function getPreguntaAleatoria($categoria, $excluirTexto = null, $racha = 0,$usuarioId = 0)
    {
        $cat = addslashes($categoria);
        $usuarioId = (int) $usuarioId;
        $noVistas = $usuarioId > 0
            ? " AND p.id NOT IN (SELECT pregunta_id FROM pregunta_respondida WHERE usuario_id = $usuarioId)"
            : "";
        $filas = $this->database->queryAll(
            "SELECT p.id, p.texto, p.opcion_1, p.opcion_2, p.opcion_3, p.opcion_correcta,
                CASE WHEN p.veces_respondidas < 5 THEN 1 //media no hay muchos datos
                     WHEN p.veces_correctas / p.veces_respondidas >= 0.7 THEN 0 //facil mucha gente acierta
                     WHEN p.veces_correctas / p.veces_respondidas <= 0.3 THEN 2 //dificil poca gente acierta
                     ELSE 1 END AS nivel
         FROM pregunta p
         JOIN categoria c ON c.id = p.categoria_id
         WHERE p.estado = 'activa' AND c.nombre = '$cat'". $noVistas
        );
        if (empty($filas) && $usuarioId > 0) {
            $borradas = $this->database->executePrepared(
                "DELETE FROM pregunta_respondida
         WHERE usuario_id = ?
           AND pregunta_id IN (SELECT p.id FROM pregunta p
                               JOIN categoria c ON c.id = p.categoria_id
                               WHERE c.nombre = ?)",
                [$usuarioId, $categoria]
            );
            if ($borradas > 0) {
                return $this->getPreguntaAleatoria($categoria, $excluirTexto, $racha, $usuarioId);
            }
        }

        $lista = [];
        foreach ($filas as $f) {
            $lista[] = [
                "id"       => (int) $f["id"],
                "nivel"    => (int) $f["nivel"],
                "texto"    => $f["texto"],
                "opciones" => [$f["opcion_1"], $f["opcion_2"], $f["opcion_3"], $f["opcion_correcta"]],
                "correcta" => 3,
            ];
        }

        // evitar repetir la última pregunta (si hay otras)
        $disponibles = [];
        foreach ($lista as $p) {
            if ($p["texto"] !== $excluirTexto) {
                $disponibles[] = $p;
            }
        }
        if (empty($disponibles)) {
            $disponibles = $lista;
        }
        if (empty($disponibles)) {
            return null;
        }

        // nivel objetivo según la racha: 0 = fácil, 1 = media, 2 = difícil
        $objetivo = $racha >= 6 ? 2 : ($racha >= 3 ? 1 : 0);

        // distancia mínima al nivel objetivo
        $mejor = 99;
        foreach ($disponibles as $p) {
            $mejor = min($mejor, abs($p["nivel"] - $objetivo));
        }

        // quedarse con las preguntas más cercanas
        $candidatas = [];
        foreach ($disponibles as $p) {
            if (abs($p["nivel"] - $objetivo) === $mejor) {
                $candidatas[] = $p;
            }
        }

        return $this->mezclarOpciones($candidatas[array_rand($candidatas)]);
    }

public function registrarRespuesta(int $preguntaId, bool $acerto)
{
    return $this->database->executePrepared(
        "UPDATE pregunta
         SET veces_respondidas = veces_respondidas + 1,
             veces_correctas = veces_correctas + ?
         WHERE id = ?",
        [$acerto ? 1 : 0, $preguntaId]
    );
}

    private function mezclarOpciones($pregunta)
    {
        $opciones = [];
        foreach ($pregunta["opciones"] as $indice => $texto) {
            $opciones[] = ["texto" => $texto, "correcta" => $indice === $pregunta["correcta"]];
        }
        shuffle($opciones);

        $pregunta["opciones"] = [];
        foreach ($opciones as $nuevoIndice => $opcion) {
            $pregunta["opciones"][] = $opcion["texto"];
            if ($opcion["correcta"]) {
                $pregunta["correcta"] = $nuevoIndice;
            }
        }
        return $pregunta;
    }

    public function reportarPregunta(int $preguntaId, int $usuarioId, string $motivo): bool
    {
        $existe = $this->database->queryOne(
            "SELECT id FROM reporte_pregunta
             WHERE pregunta_id = $preguntaId AND usuario_id = $usuarioId AND estado = 'pendiente'"
        );
        if ($existe !== null) {
            return false;
        }
        $this->database->executePrepared(
            "INSERT INTO reporte_pregunta (pregunta_id, usuario_id, motivo) VALUES (?, ?, ?)",
            [$preguntaId, $usuarioId, mb_substr($motivo, 0, 255)]
        );
        return true;
    }

    public function reportesRecientes(int $usuarioId): int
    {
        $f = $this->database->queryOne(
            "SELECT COUNT(*) AS total FROM reporte_pregunta
             WHERE usuario_id = $usuarioId AND fecha > NOW() - INTERVAL 1 DAY"
        );
        return (int) $f['total'];
    }

    public function crearPartida(int $usuarioId): int
    {
        $this->database->executePrepared(
            "INSERT INTO partida (usuario_id, puntaje_obtenido) VALUES (?, 0)",
            [$usuarioId]
        );
        $res = $this->database->queryOne("SELECT LAST_INSERT_ID() AS id");
        return (int) ($res['id'] ?? 0);
    }

    public function finalizarPartida(int $partidaId, int $puntaje): void
    {
        $this->database->executePrepared(
            "UPDATE partida SET puntaje_obtenido = ? WHERE id = ?",
            [$puntaje, $partidaId]
        );
    }

    public function registrarRespuestaPartida(int $partidaId, int $preguntaId, bool $esCorrecta): void
    {
        $correctaInt = $esCorrecta ? 1 : 0;
        $this->database->executePrepared(
            "INSERT INTO respuesta_partida (partida_id, pregunta_id, es_correcta) VALUES (?, ?, ?)",
            [$partidaId, $preguntaId, $correctaInt]
        );
    }
}
