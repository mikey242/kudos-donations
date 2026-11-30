import { __, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings as getDateSettings } from '@wordpress/date';
import type { AdminTab } from '../../AdminTabPanel';
import React from 'react';
import { useEffect, useState } from '@wordpress/element';
import { useSettingsContext } from '../../../contexts';
import { useDispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import apiFetch from '@wordpress/api-fetch';
import {
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalInputControl as InputControl,
	Button,
	ExternalLink,
	Flex,
	Icon,
} from '@wordpress/components';
import { Panel } from '../../../components';
import type { AllSettings } from '../../../../types/all-settings';
import {
	published as publishedIcon,
	update as updateIcon,
} from '@wordpress/icons';

type InstallState = 'idle' | 'installing' | 'installed' | 'failed';

const AddonPanel = () => {
	const { settings } = useSettingsContext<AllSettings>();
	const { createSuccessNotice, createErrorNotice } =
		useDispatch(noticesStore);
	const { _kudos_licence_status: licenceStatus } = settings;
	const [installState, setInstallState] = useState<InstallState>(
		window.kudos?.isAddonInstalled ? 'installed' : 'idle'
	);
	const [justInstalled, setJustInstalled] = useState(false);

	if (!licenceStatus?.valid) {
		return null;
	}

	const handleInstall = async () => {
		setInstallState('installing');
		try {
			await apiFetch({
				path: '/kudos/v1/licence/install-addon',
				method: 'POST',
			});
			setInstallState('installed');
			setJustInstalled(true);
			void createSuccessNotice(
				__('Add-on installed and activated.', 'kudos-donations'),
				{ type: 'snackbar' }
			);
		} catch (error) {
			setInstallState('failed');
			// The server explains why, e.g. an expired licence; fall back to a general message.
			const message = (error as { message?: string } | null)?.message;
			void createErrorNotice(
				message ||
					__(
						'Failed to install add-on. Please check the logs and try again.',
						'kudos-donations'
					),
				{ type: 'snackbar' }
			);
		}
	};

	let addonButton: React.ReactNode;
	if (justInstalled) {
		addonButton = (
			<Button
				type="button"
				variant="primary"
				icon={<Icon icon={updateIcon} />}
				onClick={() => window.location.reload()}
			>
				{__('Reload to apply changes', 'kudos-donations')}
			</Button>
		);
	} else if (installState === 'installed') {
		addonButton = (
			<p
				style={{
					display: 'inline-flex',
					alignItems: 'center',
					gap: '4px',
					color: 'var(--kudos-colour-success)',
				}}
			>
				<Icon icon={publishedIcon} />
				{__('Add-on installed', 'kudos-donations')}
			</p>
		);
	} else {
		addonButton = (
			<Button
				type="button"
				variant="primary"
				isBusy={installState === 'installing'}
				disabled={installState === 'installing'}
				onClick={() => void handleInstall()}
			>
				{installState === 'failed'
					? __('Retry install', 'kudos-donations')
					: __('Install add-on', 'kudos-donations')}
			</Button>
		);
	}

	return (
		<Panel header={__('Add-on', 'kudos-donations')}>
			<Flex justify="space-between" align="center">
				<span>
					{__('Kudos Donations Plus', 'kudos-donations')}{' '}
					<strong>({window.kudos.version?.plus})</strong>
				</span>
				<>{addonButton}</>
			</Flex>
		</Panel>
	);
};

const LicenceKeyPanel = () => {
	const { updateSetting, fetchSettings, settings } =
		useSettingsContext<AllSettings>();
	const { createSuccessNotice, createErrorNotice } =
		useDispatch(noticesStore);
	const {
		_kudos_licence_key: licenceKey,
		_kudos_licence_status: licenceStatus,
	} = settings;
	const [pendingKey, setPendingKey] = useState('');
	const [activating, setActivating] = useState(false);

	const isSet = !!licenceKey;

	// Picks up renewals and server-side changes without waiting for the daily check.
	useEffect(() => {
		if (!isSet) {
			return;
		}
		apiFetch<{ changed: boolean }>({
			path: '/kudos/v1/licence/refresh',
			method: 'POST',
		})
			.then((response) => {
				if (response.changed) {
					void fetchSettings();
				}
			})
			.catch(() => {});
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, []);

	const handleActivate = async () => {
		setActivating(true);
		try {
			const response = await updateSetting(
				'_kudos_licence_key',
				pendingKey as AllSettings['_kudos_licence_key']
			);
			const newStatus = (response as AllSettings)._kudos_licence_status;
			if (newStatus?.valid) {
				setPendingKey('');
				void createSuccessNotice(
					__('Licence activated', 'kudos-donations'),
					{ type: 'snackbar' }
				);
			} else {
				void createErrorNotice(
					__(
						'Invalid licence key. Please check and try again.',
						'kudos-donations'
					),
					{ type: 'snackbar' }
				);
			}
		} finally {
			setActivating(false);
		}
	};

	const handleReset = async () => {
		await updateSetting(
			'_kudos_licence_key',
			'' as AllSettings['_kudos_licence_key']
		);
		void createSuccessNotice(__('Licence reset', 'kudos-donations'), {
			type: 'snackbar',
		});
	};

	return (
		<Panel header={__('Licence key', 'kudos-donations')}>
			<p>
				{__(
					'Add additional functionality to Kudos Donations and help fund future development. Click the "Visit documentation" link below for more information.',
					'kudos-donations'
				)}
			</p>
			<InputControl
				__next40pxDefaultSize
				label={__('Licence key', 'kudos-donations')}
				value={isSet ? licenceKey : pendingKey}
				type={isSet ? 'password' : 'text'}
				readOnly={isSet}
				disabled={isSet || activating}
				onChange={isSet ? () => {} : setPendingKey}
			/>
			{licenceStatus?.valid && (
				<Flex
					justify="flex-end"
					gap={1}
					style={{
						marginBottom: '1em',
						color: 'var(--kudos-colour-success)',
					}}
				>
					<Icon icon={publishedIcon} />
					<span>
						{/* An empty expiry date means the licence doesn't expire. */}
						{licenceStatus.expires_at
							? sprintf(
									// translators: %s is the date the licence expires.
									__(
										'Valid, expires on %s',
										'kudos-donations'
									),
									// A plain date (Y-m-d): read and shown as UTC, so no
									// timezone moves it to the day before.
									dateI18n(
										getDateSettings().formats.date,
										`${licenceStatus.expires_at}T00:00:00Z`,
										'UTC'
									)
								)
							: __('Valid, does not expire', 'kudos-donations')}
					</span>
				</Flex>
			)}
			<Flex justify="space-between">
				<ExternalLink
					href="https://docs.kudosdonations.com/docs/plus"
					rel="external noreferrer noopener"
				>
					{__('Visit documentation', 'kudos-donations')}
				</ExternalLink>
				{isSet ? (
					<Button
						type="button"
						variant="link"
						isDestructive={true}
						onClick={() => void handleReset()}
					>
						{__('Reset licence', 'kudos-donations')}
					</Button>
				) : (
					<Button
						type="button"
						variant="primary"
						isBusy={activating}
						disabled={activating || !pendingKey}
						onClick={() => void handleActivate()}
					>
						{__('Activate', 'kudos-donations')}
					</Button>
				)}
			</Flex>
		</Panel>
	);
};

export const PlusTab: AdminTab = {
	name: 'plus',
	title: 'Plus',
	panels: [
		{ name: 'addon', content: <AddonPanel /> },
		{ name: 'licence-key', content: <LicenceKeyPanel /> },
	],
};
