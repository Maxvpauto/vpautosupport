<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

use Document;
use finfo;


final class Attachments
{
    private array $pending = [];

    public static function limit(): int
    {
        $upload = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $post = ini_parse_quantity((string) ini_get('post_max_size'));
        return min(10 * 1024 * 1024, $upload > 0 ? $upload : PHP_INT_MAX,
            $post > 0 ? max(0, $post - 131072) : PHP_INT_MAX);
    }

    /** Aucun nom temporaire ni chemin n'est accepté depuis le navigateur. */
    public function prepare(array $files): array
    {
        if (!$files) {
            return [];
        }
        $items = $files['files'] ?? [];
        $names = $items['name'] ?? null;
        if (count($files) !== 1 || !is_array($names) || !array_is_list($names) || count($names) > 5) {
            throw new SubmissionError('Ajoutez cinq pièces jointes au maximum.');
        }
        $result = [];
        $remaining = self::limit();
        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'pdf' => 'application/pdf'];
        $info = new finfo(FILEINFO_MIME_TYPE);
        foreach ($names as $i => $name) {
            $tmp = $items['tmp_name'][$i] ?? null;
            if (($items['error'][$i] ?? -1) !== UPLOAD_ERR_OK || !is_string($name)
                || !is_string($tmp) || !is_uploaded_file($tmp) || !mb_check_encoding($name,'UTF-8')
                || preg_match('~[\\\\/:\x00-\x1f]~', $name)) {
                throw new SubmissionError('Échec du transfert d’une pièce jointe. Vérifiez sa taille.');
            }
            $size = filesize($tmp);
            if (!$size || ($remaining -= $size) < 0) {
                throw new SubmissionError('Fichier vide ou limite totale dépassée.');
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!isset($types[$ext]) || $info->file($tmp) !== $types[$ext] || !Document::isValidDoc('file.' . $ext)
                || ($ext !== 'pdf' && @getimagesize($tmp) === false)) {
                throw new SubmissionError('Utilisez une image PNG ou JPEG ou un PDF autorisé par GLPI.');
            }
            $stem = trim(preg_replace('/[^\pL\pN _()-]+/u', '_', pathinfo($name, PATHINFO_FILENAME)));
            $prefix = 'vpa_' . bin2hex(random_bytes(16)) . '_';
            $base = $prefix . (mb_strcut($stem, 0, 100, 'UTF-8') ?: 'piece') . '.' . $ext;
            $dest = GLPI_TMP_DIR . '/' . $base;
            if (!move_uploaded_file($tmp, $dest)) {
                throw new SubmissionError('Le dépôt des fichiers est indisponible.');
            }
            $this->pending[] = $dest;
            $result['_filename'][] = $base;
            $result['_prefix_filename'][] = $prefix;
            $result['_tag_filename'][] = '';
        }
        return $result;
    }

    public function cleanup(): void
    {
        foreach ($this->pending as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->pending = [];
    }
}
