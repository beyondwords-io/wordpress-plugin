/**
 * External dependencies
 */
import { vi, describe, it, expect } from 'vitest';

/**
 * Internal dependencies
 */
import { pollContentStatus } from './poll-content-status';

describe( 'pollContentStatus', () => {
	it( 'returns a terminal status at once', async () => {
		const fetchStatus = vi.fn().mockResolvedValue( { status: 'error' } );

		await expect( pollContentStatus( { fetchStatus } ) ).resolves.toEqual( {
			status: 'error',
			timedOut: false,
		} );
		expect( fetchStatus ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'reports each non-terminal status and treats a failed fetch as one', async () => {
		const fetchStatus = vi
			.fn()
			.mockResolvedValueOnce( { status: 'queued' } )
			.mockRejectedValueOnce( new Error( 'Network' ) )
			.mockResolvedValueOnce( { status: 'processing' } )
			.mockResolvedValueOnce( { status: 'processed' } );
		const onTick = vi.fn();

		await expect(
			pollContentStatus( { fetchStatus, onTick, intervalMs: 1 } )
		).resolves.toEqual( { status: 'processed', timedOut: false } );
		expect( onTick.mock.calls ).toEqual( [
			[ 'queued' ],
			[ 'processing' ],
		] );
	} );

	it( 'times out with the last status seen', async () => {
		const fetchStatus = vi
			.fn()
			.mockResolvedValue( { status: 'processing' } );

		await expect(
			pollContentStatus( { fetchStatus, intervalMs: 1, timeoutMs: 10 } )
		).resolves.toEqual( { status: 'processing', timedOut: true } );
	} );

	it( 'skips fetches while hidden without spending the budget', async () => {
		let hiddenChecks = 0;
		const isHidden = () => ++hiddenChecks <= 5;
		const fetchStatus = vi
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

	describe( 'backing off', () => {
		/**
		 * Poll through `n` queued responses, recording each delay slept.
		 *
		 * @param {number} n       Queued responses before `processed`.
		 * @param {Object} options pollContentStatus() options.
		 * @return {Promise<number[]>} The delays, in order.
		 */
		async function delaysFor( n, options ) {
			const setTimeoutSpy = vi.spyOn( global, 'setTimeout' );
			const fetchStatus = vi.fn();
			for ( let i = 0; i < n; i++ ) {
				fetchStatus.mockResolvedValueOnce( { status: 'queued' } );
			}
			fetchStatus.mockResolvedValue( { status: 'processed' } );

			await pollContentStatus( {
				fetchStatus,
				intervalMs: 1,
				...options,
			} );

			const delays = setTimeoutSpy.mock.calls.map( ( [ , ms ] ) => ms );
			setTimeoutSpy.mockRestore();
			return delays;
		}

		it( 'keeps the interval until the given visible time has passed', async () => {
			const onBackoff = vi.fn();

			await expect(
				delaysFor( 3, { backoffAfterMs: 60000, onBackoff } )
			).resolves.toEqual( [ 1, 1, 1 ] );
			expect( onBackoff ).not.toHaveBeenCalled();
		} );

		it( 'then grows the interval up to the cap, saying so once', async () => {
			const onBackoff = vi.fn();

			await expect(
				delaysFor( 5, {
					backoffAfterMs: 0,
					maxIntervalMs: 4,
					onBackoff,
				} )
			).resolves.toEqual( [ 1.5, 2.25, 3.375, 4, 4 ] );
			expect( onBackoff ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'does not back off while the tab is hidden', async () => {
			let hiddenChecks = 0;
			const onBackoff = vi.fn();

			await expect(
				delaysFor( 1, {
					backoffAfterMs: 0,
					maxIntervalMs: 4,
					onBackoff,
					isHidden: () => ++hiddenChecks <= 2,
				} )
			).resolves.toEqual( [ 1, 1, 1.5 ] );
			expect( onBackoff ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	it( 'rejects with an AbortError when aborted', async () => {
		const controller = new AbortController();
		const fetchStatus = vi.fn().mockImplementation( async () => {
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
