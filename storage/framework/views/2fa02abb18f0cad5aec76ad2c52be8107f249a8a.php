<?php $__viewFactory->extend('layouts.app'); ?><?php $__viewFactory->startSection('content'); ?>
  <p>Hi, <strong><?= e($name) ?></strong>!</p>

  <p>
    User URL: <a href="<?= e(route('users.show', ['id' => 42])) ?>">User 42</a>
  </p>

  <?= view('partials.note', ['text' => 'This is an included partial.']) ?><?php $__viewFactory->endSection(); ?>
