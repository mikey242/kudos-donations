import type { BaseEntity } from '../../types/entity';
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Panel } from '../components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { useEntitiesContext } from '../contexts';
import { useAdminQueryParams } from '../hooks';
import {
	Button,
	Fill,
	TextControl,
	SelectControl,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalNumberControl as NumberControl,
} from '@wordpress/components';
import { SLOT_HEADER_ACTIONS } from '../slot-names';
import { arrowLeft as arrowLeftIcon } from '@wordpress/icons';

interface PostEditProps {
	fields: Field[];
}

interface FieldElement {
	value: string | number;
	label: string;
}

interface Field {
	elements?: FieldElement[];
	id: string;
	label: string;
	type: 'text' | 'email' | 'integer' | 'datetime';
	readOnly?: boolean;
}

interface NavigationButtonsProps {
	onBack: () => void;
	onSave: () => void;
}

const NavigationButtons = ({
	onBack,
	onSave,
}: NavigationButtonsProps): React.ReactNode => (
	<>
		<Button
			variant="secondary"
			icon={arrowLeftIcon}
			onClick={onBack}
			type="button"
		>
			{__('Back', 'kudos-donations')}
		</Button>
		<Button variant="primary" onClick={onSave} type="button">
			{__('Save', 'kudos-donations')}
		</Button>
	</>
);

export const SingleEntityEdit = <T extends BaseEntity>({
	fields,
}: PostEditProps): React.ReactNode => {
	const { currentEntity, handleUpdate } = useEntitiesContext<T>();
	const [formData, setFormData] = useState<T | null>(currentEntity ?? null);
	const { updateParams } = useAdminQueryParams();

	const onSave = useCallback(() => {
		void handleUpdate(formData);
	}, [formData, handleUpdate]);

	const onBack = useCallback(() => {
		void updateParams({ entity: null, tab: null });
	}, [updateParams]);

	useEffect(() => {
		setFormData(currentEntity ?? null);
	}, [currentEntity]);

	const handleFormChange = (fieldData: Record<string, unknown>) => {
		const merged = { ...formData, ...fieldData };
		setFormData(merged);
	};

	if (!formData) {
		return null;
	}

	const renderField = (field: Field) => {
		const value = formData[field.id as keyof T];

		if (field.elements && field.elements.length > 0) {
			return (
				<SelectControl
					key={field.id}
					label={field.label}
					value={String(value ?? '')}
					options={[
						{
							value: '',
							label: __('Select…', 'kudos-donations'),
						},
						...field.elements.map((el) => ({
							value: String(el.value),
							label: el.label,
						})),
					]}
					onChange={(newValue: string) =>
						handleFormChange({ [field.id]: newValue })
					}
					disabled={field.readOnly}
					__next40pxDefaultSize
				/>
			);
		}

		switch (field.type) {
			case 'integer':
				return (
					<NumberControl
						key={field.id}
						label={field.label}
						value={String(value) ?? ''}
						onChange={(newValue) =>
							handleFormChange({
								[field.id]: newValue ? Number(newValue) : null,
							})
						}
						readOnly={field.readOnly}
						__next40pxDefaultSize
					/>
				);
			case 'email':
			case 'datetime':
			case 'text':
			default:
				return (
					<TextControl
						key={field.id}
						type={field.type === 'email' ? 'email' : 'text'}
						label={field.label}
						value={String(value ?? '')}
						onChange={(newValue) =>
							handleFormChange({ [field.id]: newValue })
						}
						readOnly={field.readOnly}
						__next40pxDefaultSize
					/>
				);
		}
	};

	return (
		<>
			<Fill name={SLOT_HEADER_ACTIONS}>
				<NavigationButtons onBack={onBack} onSave={onSave} />
			</Fill>
			<Panel
				header={sprintf(
					// translators: %s is the entity singular name (e.g Transaction
					__('%s details', 'kudos-donations'),
					formData?.title
				)}
			>
				{fields.map(renderField)}
			</Panel>
		</>
	);
};
