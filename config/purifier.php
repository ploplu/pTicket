<?php

/*
| HTMLPurifier profiles (mews/purifier).
|
| "mail" cleans inbound email HTML before it is stored. Scripts, forms, event
| handlers and dangerous URLs are removed; harmless formatting and inline CSS
| survive because message bodies are shown inside a sandboxed frame.
| Inline images (cid:) are rewritten to https://cid.invalid/<content-id>
| before purifying and mapped to attachment URLs when displayed.
*/

$block = 'style|class|align';
$cell = 'style|class|align|valign|width|height|colspan|rowspan|bgcolor';

return [
    'encoding' => 'UTF-8',
    'finalize' => true,
    'ignoreNonStrings' => false,
    'cachePath' => storage_path('app/purifier'),
    'cacheFileMode' => 0755,
    'settings' => [
        'default' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',
            'HTML.Allowed' => 'div,b,strong,i,em,u,a[href|title],ul,ol,li,p,br,span,blockquote,pre,code',
            'AutoFormat.AutoParagraph' => false,
            'AutoFormat.RemoveEmpty' => true,
        ],
        'mail' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',
            'HTML.Allowed' => implode(',', [
                "p[{$block}]", "div[{$block}]", "span[style|class]", 'br', "hr[style]",
                "h1[{$block}]", "h2[{$block}]", "h3[{$block}]", "h4[{$block}]", "h5[{$block}]", "h6[{$block}]",
                'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'sub', 'sup', 'small', 'big',
                'font[color|face|size|style]', "blockquote[style|class|cite]", "pre[style|class]", 'code',
                "ul[style|class]", "ol[style|class|start]", "li[style|class]", 'dl', 'dt', 'dd',
                'table[style|class|width|border|cellpadding|cellspacing|align|bgcolor]',
                'thead', 'tbody', 'tfoot', 'caption', 'tr[style|class|bgcolor|align|valign]',
                "td[{$cell}]", "th[{$cell}]",
                'a[href|title|style]', 'img[src|alt|title|width|height|style|border]',
            ]),
            'CSS.AllowedProperties' => implode(',', [
                'font', 'font-size', 'font-weight', 'font-style', 'font-family', 'text-decoration', 'text-align',
                'color', 'background-color', 'line-height', 'letter-spacing', 'white-space',
                'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right',
                'padding', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right',
                'border', 'border-top', 'border-bottom', 'border-left', 'border-right', 'border-collapse', 'border-color', 'border-width', 'border-style',
                'width', 'max-width', 'height', 'vertical-align', 'list-style-type',
            ]),
            'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true, 'data' => true],
            'HTML.TargetBlank' => true,
            'HTML.TargetNoopener' => true,
            'HTML.TargetNoreferrer' => true,
            'HTML.Nofollow' => true,
            'AutoFormat.AutoParagraph' => false,
            'AutoFormat.RemoveEmpty' => false,
            'Core.RemoveProcessingInstructions' => true,
            'Attr.AllowedFrameTargets' => ['_blank'],
        ],
    ],
];
