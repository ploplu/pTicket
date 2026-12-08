{{-- Message body with a Formatted / Plain text switch. Without JavaScript the plain textarea is used. --}}
@php($id = $id ?? 'body')
@php($format = old('format', $format ?? 'html'))
<div class="editor" data-editor>
    <div class="editor-bar">
        <fieldset class="format-switch">
            <legend class="sr-only">{{ __('tickets.format') }}</legend>
            <label><input type="radio" name="format" value="html" @checked($format === 'html')> {{ __('tickets.format_html') }}</label>
            <label><input type="radio" name="format" value="text" @checked($format === 'text')> {{ __('tickets.format_text') }}</label>
        </fieldset>
        <div class="editor-tools" data-editor-tools>
            <button type="button" data-cmd="bold" title="{{ __('tickets.editor.bold') }}"><b>B</b></button>
            <button type="button" data-cmd="italic" title="{{ __('tickets.editor.italic') }}"><i>I</i></button>
            <button type="button" data-cmd="underline" title="{{ __('tickets.editor.underline') }}"><u>U</u></button>
            <button type="button" data-cmd="insertUnorderedList" title="{{ __('tickets.editor.ul') }}">•</button>
            <button type="button" data-cmd="insertOrderedList" title="{{ __('tickets.editor.ol') }}">1.</button>
            <button type="button" data-cmd="formatBlock" data-value="blockquote" title="{{ __('tickets.editor.quote') }}">❝</button>
            <button type="button" data-cmd="createLink" data-prompt="{{ __('tickets.editor.link_prompt') }}" title="{{ __('tickets.editor.link') }}">🔗</button>
            @if (! empty($editorImages))
                <button type="button" data-cmd="insertImage" data-prompt="{{ __('tickets.editor.image_prompt') }}" title="{{ __('tickets.editor.image') }}">🖼</button>
            @endif
            <button type="button" data-cmd="removeFormat" title="{{ __('tickets.editor.clear') }}">⨯</button>
            @if (! empty($editorCode))
                <button type="button" data-editor-code aria-pressed="false" title="{{ __('tickets.editor.code') }}">&lt;/&gt;</button>
            @endif
        </div>
        @php($faqMenu = ! empty($faqAnswers) && isset($faqArticles) && $faqArticles !== null)
        {{-- On tickets $textModules is always a list (maybe empty: the menu then says where they are made). --}}
        @php($cannedMenu = isset($textModules) && is_array($textModules) && (! empty($textModules) || ! empty($faqAnswers)))
        @if ($cannedMenu || $faqMenu)
        <div class="editor-menus">
        @endif
        @if ($cannedMenu)
            {{-- Canned replies (data in #text-modules); "::keyword" + space expands one too. --}}
            <details class="text-module-menu" data-text-modules data-none="{{ __('tickets.text_modules.none') }}">
                <summary class="btn btn-secondary btn-sm" title="{{ __('tickets.text_modules.hint') }}">📋 {{ __('tickets.text_modules.title') }}</summary>
                <div class="text-module-pop card">
                    <input type="search" placeholder="{{ __('tickets.text_modules.search') }}" aria-label="{{ __('tickets.text_modules.search') }}" data-text-module-search>
                    <ul class="plain-list" data-text-module-list></ul>
                </div>
            </details>
        @endif
        @if ($faqMenu)
            {{-- FAQ articles marked for customers (list in #faq-articles, text fetched on click). --}}
            <details class="text-module-menu" data-faq-answers data-failed="{{ __('faq.insert_failed') }}" data-none="{{ __('faq.insert_none') }}">
                <summary class="btn btn-secondary btn-sm" title="{{ __('faq.insert_hint') }}">📚 {{ __('faq.insert') }}</summary>
                <div class="text-module-pop card">
                    <input type="search" placeholder="{{ __('faq.insert_search') }}" aria-label="{{ __('faq.insert_search') }}" data-faq-search>
                    <ul class="plain-list" data-faq-list></ul>
                </div>
            </details>
        @endif
        @if ($cannedMenu || $faqMenu)
        </div>
        @endif
    </div>
    <div class="editor-area" contenteditable="true" data-editor-area role="textbox" aria-multiline="true" aria-label="{{ $editorLabel ?? __('tickets.message') }}" hidden></div>
    <label for="{{ $id }}" class="sr-only">{{ $editorLabel ?? __('tickets.message') }}</label>
    <textarea id="{{ $id }}" name="body" rows="{{ $editorRows ?? 8 }}" data-editor-source>{{ old('body', $editorValue ?? '') }}</textarea>
</div>
@error('body')<div class="error">{{ $message }}</div>@enderror
