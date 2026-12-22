<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead($title ?? '') ?>
<?= Ui::empty(t('ui.no_edition'), 'flag') ?>
