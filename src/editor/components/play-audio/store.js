/**
 * WordPress dependencies
 */
import { createReduxStore, register } from '@wordpress/data';

const DEFAULT_STATE = {
	isSlow: false,
	result: null,
};

const reducer = ( state = DEFAULT_STATE, action ) => {
	switch ( action.type ) {
		case 'RESET_GENERATION_WAIT':
			return DEFAULT_STATE;
		case 'MARK_GENERATION_SLOW':
			return { ...state, isSlow: true };
		case 'FINISH_GENERATION_WAIT':
			return { isSlow: false, result: action.result };
	}

	return state;
};

const actions = {
	resetGenerationWait: () => ( { type: 'RESET_GENERATION_WAIT' } ),
	markGenerationSlow: () => ( { type: 'MARK_GENERATION_SLOW' } ),

	/**
	 * Record how the wait for a generate job ended; `failed` when it broke instead.
	 *
	 * @param {{status: (string|undefined), timedOut: boolean, failed: boolean}} result How it ended.
	 * @return {Object} Action.
	 */
	finishGenerationWait: ( result ) => ( {
		type: 'FINISH_GENERATION_WAIT',
		result,
	} ),
};

const selectors = {
	isGenerationSlow: ( state ) => state.isSlow,
	getGenerationResult: ( state ) => state.result,
};

// One wait per editor, shared by every panel that shows it.
export const store = createReduxStore( 'beyondwords/generation', {
	reducer,
	actions,
	selectors,
} );

register( store );
