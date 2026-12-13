<?php use App\Core\View;
/** Fields of a form (Forms::structure). Expects $structure. */
$types = ['text' => 'Text', 'email' => 'E-mail', 'tel' => 'Phone', 'select' => 'Choice', 'textarea' => 'Long text', 'checkbox' => 'Checkbox', 'number' => 'Number', 'date' => 'Date', 'radio' => 'Option', 'url' => 'Link'];
$known = ['consent' => 'GDPR consent (required by /obrazec); its wording is stored and sent to Make as gdpr_text', 'obvescanje' => 'Marketing consent', 'ime' => 'Name', 'priimek' => 'Surname', 'email' => 'E-mail', 'telefon' => 'Phone'];
?>
<?php if (!$structure || !$structure['fields']): ?>
    <p class="muted small">The form was not found in any page, so its fields can't be shown.</p>
<?php else: ?>
<table class="table">
    <thead><tr><th>Field (name)</th><th>Label on the page</th><th>Type</th><th>Required</th></tr></thead>
    <tbody>
    <?php foreach ($structure['fields'] as $fl): ?>
        <tr><td class="mono small"><?= View::e($fl['name']) ?><?= isset($known[$fl['name']]) ? '<br><span class="muted">' . View::e($known[$fl['name']]) . '</span>' : '' ?></td>
            <td class="small"><?= View::e($fl['label'] ?: '-') ?><?= $fl['options'] ? '<br><span class="muted">' . View::e(implode(' | ', $fl['options'])) . '</span>' : '' ?></td>
            <td class="small"><?= View::e($types[$fl['type']] ?? $fl['type']) ?></td>
            <td><?= $fl['required'] ? 'Yes' : '<span class="muted">No</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
<p class="help">After sending: <?= $structure['inline'] ? 'the thank-you text is shown in place of the form ("' . View::e((string) $structure['success']) . '").' : 'the visitor goes to the thank-you page set in Forms &gt; Settings.' ?></p>
<?php endif; ?>
