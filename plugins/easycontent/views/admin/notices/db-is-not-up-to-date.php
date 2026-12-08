<?php
/**
 * @var string $currentVersion
 * @var string $newVersion
 */

// Everything OK with that <p> tags. This is small hack to make notices manager render table properly
// TODO: Fix this hack
?>
<strong>EasyContent: </strong> <?= __( 'Your database is not up to date!', EASYCONTENT_TXTDOMAIN ) ?></p>
<table>
    <tbody>
        <tr>
            <td><?= __( 'Current DB version', EASYCONTENT_TXTDOMAIN ) ?>: </td>
            <td><?= $currentVersion ?></td>
        </tr>
        <tr>
            <td><?= __( 'New DB version', EASYCONTENT_TXTDOMAIN ) ?>: </td>
            <td><?= $newVersion ?></td>
        </tr>
    </tbody>
</table>

<!-- TODO: make that link work!! -->
<p><?= __( 'Do you want to', EASYCONTENT_TXTDOMAIN ) ?> <a href="#"><?= __( 'fix it now', EASYCONTENT_TXTDOMAIN ) ?></a>?
