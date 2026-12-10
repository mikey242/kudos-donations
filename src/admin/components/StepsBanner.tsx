import React from 'react';
import { Button, Card, CardBody, Icon } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import {
	close as closeIcon,
	published as publishedIcon,
} from '@wordpress/icons';

type StepState = 'done' | 'locked' | 'active';

const stepStateStyles: Record<
	StepState,
	{
		background: string;
		circleBackground: string;
		circleColor?: string;
		border?: string;
	}
> = {
	done: {
		background: 'rgba(53, 172, 53, 0.1)',
		circleBackground: 'var(--kudos-colour-success)',
	},
	locked: {
		background: 'rgba(0,0,0,0.04)',
		circleBackground: '#bbb',
	},
	active: {
		background:
			'var(--wpds-color-background-surface-brand, color-mix(in oklch, var(--wp-admin-theme-color, #3858e9) 10%, white))',
		circleBackground:
			'var(--wpds-color-background-interactive-brand-strong, var(--wp-admin-theme-color, #3858e9))',
		circleColor:
			'var(--wpds-color-foreground-interactive-brand-strong, #fff)',
		border: '1px solid var(--wp-admin-theme-color)',
	},
};

export interface StepsBannerStep {
	id: string;
	label: string;
	done: boolean;
	hidden?: boolean;
	description?: string;
	onClick: () => void;
}

interface StepsBannerProps {
	title: string;
	counterLabel?: string;
	steps: StepsBannerStep[];
	className?: string;
	completedMessage?: React.ReactNode;
	onClose?: () => void;
}

export const StepsBanner = ({
	title,
	counterLabel,
	steps,
	className,
	completedMessage,
	onClose,
}: StepsBannerProps) => {
	const visibleSteps = steps.filter((s) => !s.hidden);
	const resolvedSteps = visibleSteps.map((step, i) => {
		const locked = visibleSteps.slice(0, i).some((s) => !s.done);
		let state: StepState = 'active';
		if (step.done) {
			state = 'done';
		} else if (locked) {
			state = 'locked';
		}
		return {
			...step,
			locked,
			number: i + 1,
			styles: stepStateStyles[state],
		};
	});

	const doneCount = visibleSteps.filter((s) => s.done).length;
	const currentStep = resolvedSteps.find((s) => !s.done && !s.locked);
	const showCompleted =
		!!completedMessage && visibleSteps.every((s) => s.done);

	return (
		<Card
			className={className}
			size="large"
			style={{ position: 'relative' }}
		>
			<div
				style={{
					height: '4px',
					background:
						'var(--wpds-color-background-track-neutral, #dbdbdb)',
					borderRadius: '2px 2px 0 0',
				}}
			>
				<div
					style={{
						height: '100%',
						width: `${resolvedSteps.length ? (doneCount / resolvedSteps.length) * 100 : 0}%`,
						background: 'var(--kudos-colour-success)',
						borderRadius: '2px 2px 0 0',
						transition: 'width 0.3s ease',
					}}
				/>
			</div>
			{onClose && (
				<Button
					icon={closeIcon}
					label={__('Dismiss', 'kudos-donations')}
					onClick={onClose}
					style={{
						position: 'absolute',
						right: '1em',
						top: '1em',
						borderRadius: '50%',
					}}
				/>
			)}
			<CardBody>
				{!showCompleted ? (
					<>
						<h2 style={{ textAlign: 'center', marginTop: 0 }}>
							{title}
						</h2>
						<div
							style={{
								display: 'flex',
								alignItems: 'center',
								justifyContent: 'space-between',
							}}
						>
							{counterLabel && (
								<strong style={{ whiteSpace: 'nowrap' }}>
									{counterLabel} ({doneCount}/
									{resolvedSteps.length})
								</strong>
							)}
							<div
								style={{
									display: 'flex',
									alignItems: 'center',
									justifyContent: 'space-evenly',
									flex: 1,
								}}
							>
								{resolvedSteps.map((step) => (
									<Button
										key={step.id}
										style={{
											background: step.styles.background,
											border: step.styles.border,
											borderRadius: '20px',
										}}
										onClick={step.onClick}
										disabled={step.done || step.locked}
										icon={
											step.done ? (
												<Icon
													icon={publishedIcon}
													style={{
														color: 'var(--kudos-colour-success)',
														flexShrink: 0,
													}}
												/>
											) : (
												<span
													style={{
														display: 'inline-flex',
														alignItems: 'center',
														justifyContent:
															'center',
														width: '20px',
														height: '20px',
														borderRadius: '50%',
														background:
															step.styles
																.circleBackground,
														color:
															step.styles
																.circleColor ??
															'white',
														fontSize: '11px',
														fontWeight: 600,
														flexShrink: 0,
													}}
												>
													{step.number}
												</span>
											)
										}
									>
										{step.label}
									</Button>
								))}
							</div>
						</div>
						{currentStep?.description && (
							<p
								className="kudos-steps-banner-description"
								style={{
									textAlign: 'center',
									margin: '1em auto 0',
									maxWidth: '40em',
									color: 'var(--wpds-color-foreground-content-neutral-weak, #6e6e6e)',
								}}
							>
								{currentStep.description}
							</p>
						)}
					</>
				) : (
					completedMessage
				)}
			</CardBody>
		</Card>
	);
};
