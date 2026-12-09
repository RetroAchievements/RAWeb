import { useAnimationControls, useReducedMotion } from 'motion/react';
import * as m from 'motion/react-m';
import type { DragEvent, FC, ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { cn } from '@/common/utils/cn';

import type { AttachmentPickError } from '../../models';
import { attachmentMotion } from '../../utils/attachmentMotion';
import { AttachmentFloppy } from '../AttachmentFloppy';

interface AttachmentDropZoneProps {
  children: ReactNode;
  isEmpty: boolean;
  onBrowse: () => void;
  onDropFiles: (files: File[]) => void;
  pickError: AttachmentPickError | null;
  shouldPromptFadeIn: boolean;
}

export const AttachmentDropZone: FC<AttachmentDropZoneProps> = ({
  children,
  isEmpty,
  onBrowse,
  onDropFiles,
  pickError,
  shouldPromptFadeIn,
}) => {
  const { t } = useTranslation();

  const [isDraggingFiles, setIsDraggingFiles] = useState(false);
  const [isFloppyReading, setIsFloppyReading] = useState(false);

  // Children fire their own dragenter and dragleave events.
  const dragDepthRef = useRef(0);

  const doesPreferReducedMotion = useReducedMotion();
  const shakeControls = useAnimationControls();

  const shakenPickErrorRef = useRef(pickError);

  useEffect(() => {
    if (pickError === shakenPickErrorRef.current) {
      return;
    }

    shakenPickErrorRef.current = pickError;

    if (!pickError || doesPreferReducedMotion) {
      return;
    }

    void shakeControls.start({
      x: attachmentMotion.shake.keyframes,
      transition: attachmentMotion.shake.transition,
    });
  }, [doesPreferReducedMotion, pickError, shakeControls]);

  return (
    <m.div
      animate={shakeControls}
      data-dragging={isDraggingFiles}
      className={cn(
        'group grid min-h-36 rounded-lg border-2',
        'transition-[border-color,background-color] duration-150',
        'data-[dragging=true]:border-link data-[dragging=true]:bg-neutral-800/60',
        'light:data-[dragging=true]:bg-neutral-100',
        isEmpty
          ? 'border-dashed border-neutral-700 hover:border-neutral-500 light:border-neutral-300 light:hover:border-neutral-400'
          : 'border-solid border-neutral-700 light:border-neutral-200',
      )}
      onDragEnter={(event) => {
        if (!hasDraggedFiles(event)) {
          return;
        }

        dragDepthRef.current += 1;
        setIsDraggingFiles(true);

        setIsFloppyReading(false);
      }}
      onDragOver={(event) => {
        if (!hasDraggedFiles(event)) {
          return;
        }

        // Without this, the browser navigates away to show the dropped file.
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
      }}
      onDragLeave={() => {
        dragDepthRef.current = Math.max(dragDepthRef.current - 1, 0);
        if (!dragDepthRef.current) {
          setIsDraggingFiles(false);
        }
      }}
      onDrop={(event) => {
        event.preventDefault();
        dragDepthRef.current = 0;
        setIsDraggingFiles(false);

        onDropFiles(Array.from(event.dataTransfer.files));
      }}
    >
      {isEmpty ? (
        <m.button
          initial={shouldPromptFadeIn ? { opacity: 0 } : false}
          animate={{ opacity: 1 }}
          transition={{ duration: 0.2, ease: attachmentMotion.ease }}
          type="button"
          className={cn(
            'flex cursor-pointer flex-col items-center justify-center gap-3 rounded-md px-4 py-6',
            'focus-visible:ring-1 focus-visible:ring-neutral-300 focus-visible:outline-hidden',
            'light:focus-visible:ring-neutral-950',
          )}
          onClick={() => {
            onBrowse();
            setIsFloppyReading(true);
          }}
        >
          <AttachmentFloppy
            state={getFloppyState({ isDraggingFiles, isFloppyReading })}
            className={cn(
              'transition-[translate] duration-200 ease-[cubic-bezier(0.23,1,0.32,1)]',
              'group-hover:-translate-y-px motion-reduce:translate-none',
            )}
            onReadEnd={() => setIsFloppyReading(false)}
          />

          <span className="text-sm text-neutral-300 light:text-neutral-600">
            <span className="pointer-coarse:hidden">
              {t('Drop a save state from just before the problem')}
            </span>
            <span className="hidden pointer-coarse:inline">
              {t('Tap to add a save state from just before the problem')}
            </span>
          </span>
        </m.button>
      ) : (
        children
      )}
    </m.div>
  );
};

function hasDraggedFiles(event: DragEvent<HTMLElement>): boolean {
  return event.dataTransfer.types.includes('Files');
}

interface FloppyStateInputs {
  isDraggingFiles: boolean;
  isFloppyReading: boolean;
}

function getFloppyState({ isDraggingFiles, isFloppyReading }: FloppyStateInputs) {
  if (isDraggingFiles) {
    return 'leaning';
  }

  if (isFloppyReading) {
    return 'reading';
  }

  return 'idle';
}
