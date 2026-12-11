<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * OpenAPI 3.1 description of /api/v1 (public at /api/v1/openapi.json, holds no secrets).
 * ChatGPT: Custom GPT → Actions → Import from URL; Authentication "API key", type Bearer, value "<public id>.<secret>".
 */
final class ApiSpec
{
    public static function openapi(string $baseUrl): array
    {
        $id = ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
        $q = fn(string $n, string $d, string $t = 'string') => ['name' => $n, 'in' => 'query', 'required' => false, 'description' => $d, 'schema' => ['type' => $t]];
        $json = fn(string $ref) => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => "#/components/schemas/{$ref}"]]]];
        $ok = fn(string $d) => ['description' => $d, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true]]]];
        $errors = ['401' => ['description' => 'Missing, wrong, revoked or expired key'], '403' => ['description' => 'Not allowed for this key (e.g. publishing)'],
                   '422' => ['description' => 'Invalid input'], '428' => ['description' => 'Read GET /instructions first'], '429' => ['description' => 'Rate limit']];
        $op = fn(string $opId, string $summary, array $extra = []) => ['operationId' => $opId, 'summary' => $summary, 'responses' => ['200' => $ok('OK')] + $errors] + $extra;

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'inc.si content API', 'version' => ApiGuide::VERSION,
                       'description' => 'Create and edit articles and pages on inc.si, upload media and edit the automatic e-mails sent after forms. Always call getInstructions first and follow them: they contain the publishing workflow, the house rules and the graphic identity (design system). Nothing can be deleted.'],
            'servers' => [['url' => "{$baseUrl}/api/v1"]],
            'security' => [['bearer' => []]],
            'paths' => [
                '/instructions' => ['get' => $op('getInstructions', 'Instructions for AI assistants (read first): workflow, rules, design system, elements')],
                '/categories' => ['get' => $op('listCategories', 'Content categories and their URL prefixes')],
                '/authors' => ['get' => $op('listAuthors', 'Authors to choose from: every publication needs author_id')],
                '/elements' => ['get' => $op('getElements', 'Design-system components and placeholders; with id= returns the HTML of one component', ['parameters' => [$q('id', 'Component id, e.g. c-faq')]])],
                '/icons' => ['get' => $op('searchIcons', 'Search icon names for {icon:name 24}', ['parameters' => [$q('q', 'Part of the name, e.g. shield')]])],
                '/content' => [
                    'get' => $op('listContent', 'List articles and pages', ['parameters' => [$q('category', 'pages, noindex, izobrazevalno or novice'), $q('status', 'draft or published'), $q('q', 'Search in title, URL and excerpt'), $q('page', 'Page number', 'integer'), $q('per_page', '1-50', 'integer')]]),
                    'post' => $op('createContent', 'Create an article or page (draft unless the key may publish and status=published; with JavaScript it waits for approval)', ['requestBody' => $json('ContentInput'), 'responses' => ['201' => $ok('Created')] + $errors]),
                ],
                '/content/{id}' => [
                    'get' => $op('getContent', 'One article or page with its full HTML body', ['parameters' => [$id]]),
                    'patch' => $op('updateContent', 'Change the fields you send (others stay as they are)', ['parameters' => [$id], 'requestBody' => $json('ContentInput')]),
                    'post' => $op('updateContentPost', 'Same as PATCH, for clients without PATCH', ['parameters' => [$id], 'requestBody' => $json('ContentInput')]),
                ],
                '/media' => [
                    'get' => $op('listMedia', 'Search the media library', ['parameters' => [$q('q', 'Search in name, alt text and title'), $q('kind', 'image, document or video'), $q('page', 'Page number', 'integer'), $q('per_page', '1-50', 'integer')]]),
                    'post' => $op('uploadMedia', 'Upload an image (JPG, PNG, WebP, GIF, AVIF) or PDF from a link, a file in the chat (ChatGPT) or base64. Images become WebP automatically.', [
                        'requestBody' => ['required' => true, 'content' => [
                            'application/json' => ['schema' => ['$ref' => '#/components/schemas/MediaUpload']],
                            'multipart/form-data' => ['schema' => ['type' => 'object', 'properties' => ['file' => ['type' => 'string', 'format' => 'binary'], 'alt' => ['type' => 'string'], 'title' => ['type' => 'string']], 'required' => ['file']]],
                        ]],
                        'responses' => ['201' => $ok('Uploaded; use item.id and item.html')] + $errors]),
                ],
                '/media/{id}' => [
                    'get' => $op('getMedia', 'One media file', ['parameters' => [$id]]),
                    'patch' => $op('updateMedia', 'Change alt text or title', ['parameters' => [$id], 'requestBody' => $json('MediaInput')]),
                ],
                '/forms' => ['get' => $op('listForms', 'Forms that can trigger automatic e-mails (form_key for automations)')],
                '/automations' => [
                    'get' => $op('listAutomations', 'Automatic e-mails sent after a form', ['parameters' => [$q('form', 'form_key filter')]]),
                    'post' => $op('createAutomation', 'Create an e-mail sequence (inactive unless the key may publish and is_active=true)', ['requestBody' => $json('AutomationInput'), 'responses' => ['201' => $ok('Created')] + $errors]),
                ],
                '/automations/{id}' => [
                    'get' => $op('getAutomation', 'One sequence with all its e-mails', ['parameters' => [$id]]),
                    'patch' => $op('updateAutomation', 'Change the fields you send', ['parameters' => [$id], 'requestBody' => $json('AutomationInput')]),
                    'post' => $op('updateAutomationPost', 'Same as PATCH, for clients without PATCH', ['parameters' => [$id], 'requestBody' => $json('AutomationInput')]),
                ],
            ],
            'components' => [
                'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => '<public id>.<secret> from Admin → API']],
                'schemas' => [
                    'ContentInput' => ['type' => 'object', 'properties' => [
                        'category' => ['type' => 'string', 'enum' => ApiGuide::CATEGORY_SLUGS, 'description' => 'Required when creating'],
                        'title' => ['type' => 'string', 'description' => 'Required when creating. Shown as the H1.'],
                        'author_id' => ['type' => 'integer', 'description' => 'Required when creating: one of GET /authors'],
                        'css' => ['type' => 'string', 'description' => 'Page CSS (optional). Code-running and foreign url()/@import parts are removed.'],
                        'js' => ['type' => 'string', 'description' => 'Page JavaScript (optional). Never runs until an administrator approves it; publishing waits for that approval.'],
                        'slug' => ['type' => 'string', 'description' => 'URL part; made from the title when empty'],
                        'parent_id' => ['type' => ['integer', 'null'], 'description' => 'Parent page (pages only)'],
                        'excerpt' => ['type' => 'string', 'description' => '1-2 sentences for lists and sharing'],
                        'body' => ['type' => 'string', 'description' => 'HTML built from the design-system components (no h1, no <style>, no <script>; executable code is removed)'],
                        'meta_title' => ['type' => 'string', 'description' => 'At most 60 characters'],
                        'meta_description' => ['type' => 'string', 'description' => '70-160 characters'],
                        'focus_keyword' => ['type' => 'string'],
                        'featured_media_id' => ['type' => ['integer', 'null']],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'published']],
                        'published_at' => ['type' => 'string', 'format' => 'date-time'],
                    ]],
                    'MediaUpload' => ['type' => 'object', 'properties' => [
                        'filename' => ['type' => 'string', 'description' => 'e.g. bitcoin-graf.jpg (becomes the SEO file name; required with data_base64)'],
                        'url' => ['type' => 'string', 'description' => 'Public https link to the file; the site downloads it (max 20 MB). Use this OR data_base64 OR openaiFileIdRefs.'],
                        'openaiFileIdRefs' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'ChatGPT: a file the user added to the chat (the first one is uploaded).'],
                        'data_base64' => ['type' => 'string', 'description' => 'File content, base64 (max 20 MB)'],
                        'alt' => ['type' => 'string', 'description' => 'Slovenian alt text'], 'title' => ['type' => 'string'],
                    ]],
                    'MediaInput' => ['type' => 'object', 'properties' => ['alt' => ['type' => 'string'], 'title' => ['type' => 'string']]],
                    'AutomationInput' => ['type' => 'object', 'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Internal name. Required when creating.'],
                        'form_key' => ['type' => 'string', 'description' => 'Form that starts the sequence (GET /forms). Required when creating.'],
                        'is_active' => ['type' => 'boolean', 'description' => 'Needs a key that may publish'],
                        'stop_on_forms' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Form keys that end the sequence for a person who also sends them (default posvet)'],
                        'steps' => ['type' => 'array', 'description' => 'The whole list of e-mails in sending order (required when creating). Items with id change that e-mail, items without id are new, e-mails left out are removed.',
                            'items' => ['type' => 'object', 'properties' => [
                                'id' => ['type' => 'integer'],
                                'delay_minutes' => ['type' => 'integer', 'description' => 'Step 1: after the form (0 = right away). Later steps: after the previous e-mail.'],
                                'requires_marketing' => ['type' => 'boolean', 'description' => 'Always true for steps after the first'],
                                'subject' => ['type' => 'string'],
                                'body' => ['type' => 'string', 'description' => 'Plain text. Placeholders: ' . implode(' ', Automations::PLACEHOLDERS)],
                                'file_media_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Up to 5 PDFs, sent as download links at {prenos}'],
                            ]]],
                    ]],
                ],
            ],
        ];
    }
}
