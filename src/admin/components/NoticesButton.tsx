import { Button, Dropdown, Notice } from '@wordpress/components';
import { bell } from '@wordpress/icons';
import type { AdminNotice } from '../hooks/use-admin-notices';
import type { ReactNode } from 'react';

interface NoticesButtonProps {
	notices: AdminNotice[];
	onRemove: (id: string) => void;
}

export const NoticesButton = ({
	notices,
	onRemove,
}: NoticesButtonProps): ReactNode => {
	const count = notices.length;

	if (count === 0) {
		return null;
	}

	return (
		<Dropdown
			style={{ position: 'relative', lineHeight: 0 }}
			// Focus the popover container itself (not its first button): the dropdown only
			// closes on focus-outside, which never fires if focus never entered the popover.
			focusOnMount
			popoverProps={{ placement: 'bottom-end' }}
			renderToggle={({ isOpen, onToggle }) => (
				<>
					<Button
						variant="secondary"
						icon={bell}
						style={{ borderRadius: '50%' }}
						label={`${count} notification${count !== 1 ? 's' : ''}`}
						onClick={onToggle}
						aria-expanded={isOpen}
					/>
					<span
						style={{
							position: 'absolute',
							top: '-4px',
							right: '-4px',
							background:
								'var(--wpds-color-background-interactive-error-strong, #cc1818)',
							color: 'var(--wpds-color-foreground-interactive-error-strong, #f2efef)',
							borderRadius: '50%',
							fontSize: '10px',
							width: '18px',
							height: '18px',
							display: 'flex',
							alignItems: 'center',
							justifyContent: 'center',
							fontWeight: 600,
							pointerEvents: 'none',
							zIndex: 1,
						}}
					>
						{count}
					</span>
				</>
			)}
			renderContent={() => (
				<div
					style={{
						minWidth: '320px',
						maxWidth: '480px',
						padding: '8px',
						display: 'grid',
						gap: '4px',
					}}
				>
					{notices.map((notice) => (
						<Notice
							isDismissible={notice.isDismissible}
							key={notice.id}
							status={notice.status}
							onDismiss={() => onRemove(notice.id)}
							__unstableHTML
						>
							{notice.content}
						</Notice>
					))}
				</div>
			)}
		/>
	);
};
