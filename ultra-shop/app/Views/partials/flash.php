<?php

declare(strict_types=1);

/** @var list<array{type:string, message:string}> $flashes */

?>
<?php foreach ($flashes as $flash): ?>
    <div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
<?php endforeach; ?>
