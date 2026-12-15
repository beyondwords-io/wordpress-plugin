/* global describe, it, expect, jest */

/**
 * Internal dependencies
 */
import { pollContentStatus } from './poll-content-status';

describe( 'pollContentStatus', () => {
	it( 'returns a terminal status at once', async () => {
		const fetchStatus = jest.fn().mockResolvedValue( { status: 'error' } );

		await expect( pollContentStatus( { fetchStatus } ) ).resolves.toEqual( {
			status: 'error',
			timedOut: false,
		} );
		expect( fetchStatus ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'reports each non-terminal status and treats a failed fetch as one', async () => {
		const fetchStatus = jest
			.fn()
			.mockResolvedValueOnce( { status: 'queued' } )
			.mockRejectedValueOnce( new Error( 'Network' ) )
			.mockResolvedValueOnce( { status: 'processing' } )
			.mockResolvedValueOnce( { status: 'processed' } );
		const onTick = jest.fn();

		await expect(
			pollContentStatus( { fetchStatus, onTick, intervalMs: 1 } )
		).resolves.toEqual( { status: 'processed', timedOut: false } );
		expect( onTick.mock.calls ).toEqual( [
			[ 'queued' ],
			[ 'processing' ],
		] );
	} );

	it( 'times out with the last status seen', async () => {
		const fetchStatus = jest
			.fn()
			.mockResolvedValue( { status: 'processing' } );

		await expect(
			pollContentStatus( { fetchStatus, intervalMs: 1, timeoutMs: 10 } )
		).resolves.toEqual( { status: 'processing', timedOut: true } );
	} );

	it( 'skips fetches while hidden without spending the budget', async () => {
		let hiddenChecks = 0;
		const isHidden = () => ++hiddenChecks <= 5;
		const fetchStatus = jest
			.fn()
			.mockResolvedValue( { status: 'processed' } );

		// Five hidden cycles outlast the budget; only visible time counts.
		await expect(
			pollContentStatus( {
				fetchStatus,
				isHidden,
				intervalMs: 10,
				timeoutMs: 30,
			} )
		).resolves.toEqual( { status: 'processed', timedOut: false } );
		expect( fetchStatus ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'rejects with an AbortError when aborted', async () => {
		const controller = new AbortController();
		const fetchStatus = jest.fn().mockImplementation( async () => {
			controller.abort();
			return { status: 'queued' };
		} );

		await expect(
			pollContentStatus( {
				fetchStatus,
				intervalMs: 1,
				signal: controller.signal,
			} )
		).rejects.toMatchObject( { name: 'AbortError' } );
	} );
} );
