<?php

namespace App\Support;

use RuntimeException;

/** Imagem recusada antes de a abrir; a mensagem é para mostrar ao dono. */
class ImageRejected extends RuntimeException {}
