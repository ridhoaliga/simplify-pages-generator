(function($) {
    'use strict';

    // First, ensure we are in the Elementor editor and our placeholder data is available.
    if (typeof elementor === 'undefined' || typeof spgEditorData === 'undefined' || !spgEditorData.placeholders) {
        return;
    }

    const placeholders = spgEditorData.placeholders;

    /**
     * The core function. It recursively finds and replaces placeholders in any value.
     * It handles strings, arrays of strings, and objects with string values.
     * @param {*} value - The setting value to process.
     * @returns {*} The processed value with placeholders replaced.
     */
    function replacePlaceholdersRecursively(value) {
        // If it's a string, perform the replacement.
        if (typeof value === 'string' && value.includes('{{spg_')) {
            let processedValue = value;
            for (const placeholder in placeholders) {
                if (placeholders.hasOwnProperty(placeholder)) {
                    // Use a global regex to replace all occurrences of the placeholder.
                    const regex = new RegExp(placeholder.replace(/[-\/\\^$*+?.()|[\]{}]/g, '\\$&'), 'g');
                    processedValue = processedValue.replace(regex, placeholders[placeholder]);
                }
            }
            return processedValue;
        }

        // If it's an array, process each item recursively.
        if (Array.isArray(value)) {
            return value.map(item => replacePlaceholdersRecursively(item));
        }

        // If it's a plain object, process each property recursively.
        if (typeof value === 'object' && value !== null && value.constructor === Object) {
            const newObj = {};
            for (const key in value) {
                if (value.hasOwnProperty(key)) {
                    newObj[key] = replacePlaceholdersRecursively(value[key]);
                }
            }
            return newObj;
        }

        // For all other data types (numbers, booleans, null), return them as is.
        return value;
    }

    /**
     * This is the main filter function that Elementor will call.
     * It intercepts a widget's settings *before* the preview is rendered.
     * @param {Object} settings - The original settings of the widget.
     * @param {Backbone.Model} model - The model of the widget.
     * @returns {Object} The settings object after placeholders have been replaced.
     */
    function onGetRenderAttributes(settings, model) {
        // We process the entire settings object recursively to find and replace placeholders.
        // This is the key step. We are modifying the data, not the HTML.
        const newSettings = replacePlaceholdersRecursively(settings);
        return newSettings;
    }

    // This is the official, stable hook for filtering widget data before rendering in the editor.
    // We apply our function to it.
    elementor.hooks.addFilter('elements/widget/get_render_attributes', onGetRenderAttributes);

})(jQuery);