import wordpress from '@wordpress/eslint-plugin';

// Gutenberg core's JSDoc type forms; see "JSDoc types" in AGENTS.md.
const jsdocTypeForms = [
	{
		comment: 'JsdocBlock:has(JsdocTypeOptional[meta.position="suffix"])',
		context: 'any',
		message:
			'Mark an optional param as `{type} [name]`, not `{type=} name`.',
	},
	{
		comment:
			'JsdocBlock:has(JsdocTypeGeneric[left.value="Array"][meta.brackets="angle"]:not(:has(JsdocTypeObject)))',
		context: 'any',
		message:
			'Write a plain array as `Type[]`; keep `Array<{…}>` for object items.',
	},
	{
		comment:
			'JsdocBlock:has(:matches(JsdocTag, JsdocTypeObjectField, JsdocTypeKeyValue) > JsdocTypeParenthesis > JsdocTypeUnion)',
		context: 'any',
		message:
			'Write a union bare, e.g. `string|undefined`, not in brackets.',
	},
];

export default [
	...wordpress.configs.recommended,
	{
		rules: {
			'jsdoc/reject-function-type': 'error',
			'jsdoc/reject-any-type': 'error',
			'jsdoc/no-restricted-syntax': [
				'error',
				{ contexts: jsdocTypeForms },
			],
		},
	},
];
