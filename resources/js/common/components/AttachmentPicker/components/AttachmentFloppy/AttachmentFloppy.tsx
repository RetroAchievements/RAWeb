import type { Variants } from 'motion/react';
import { useReducedMotion } from 'motion/react';
import * as m from 'motion/react-m';
import type { FC } from 'react';

import { attachmentMotion } from '../../utils/attachmentMotion';

/**
 * Sourced from https://saveshuttle.app.
 */

interface AttachmentFloppyProps {
  onReadEnd: () => void;
  state: 'idle' | 'leaning' | 'reading';

  className?: string;
}

/**
 * A 17x17 pixel SVG sprite. Each fill color is one path of 1-unit rects.
 */
export const AttachmentFloppy: FC<AttachmentFloppyProps> = ({ className, onReadEnd, state }) => {
  const doesPreferReducedMotion = useReducedMotion();

  return (
    <m.svg
      viewBox="0 0 17 17"
      width={34}
      height={34}
      overflow="visible"
      shapeRendering="crispEdges"
      aria-hidden={true}
      data-state={state}
      className={className}
      animate={state}
      onAnimationComplete={(definition) => {
        if (definition === 'reading') {
          onReadEnd();
        }
      }}
    >
      <path
        className="fill-black opacity-50 light:fill-[#c3c7d0] light:opacity-100"
        d="M15 3h1v12H15zM2 15h14v1H2z"
      />

      <m.g style={{ originY: 1 }} variants={doesPreferReducedMotion ? undefined : diskVariants}>
        <m.g variants={doesPreferReducedMotion ? undefined : readVariants}>
          <path
            className="fill-[#646078] light:fill-[#2e2a36]"
            d="M11 1h2v1H11zM2 2h2v1H2zM11 2h3v1H11zM2 3h2v1H2zM11 3h3v1H11zM2 4h2v1H2zM11 4h3v1H11zM2 5h2v1H2zM11 5h3v1H11zM2 6h1v1H2zM12 6h2v1H12zM2 7h12v1H2zM2 8h1v1H2zM13 8h1v1H13zM2 9h1v1H2zM13 9h1v1H13zM2 10h1v1H2zM13 10h1v1H13zM2 11h1v1H2zM13 11h1v1H13zM2 12h1v1H2zM13 12h1v1H13zM2 13h1v1H2z"
          />
          <path className="fill-[#8c889a] light:fill-[#5c5962]" d="M1 1h3v1H1zM1 2h1v11H1z" />
          <path
            className="fill-[#2d2a35] light:fill-[#19171e]"
            d="M13 1h1v1H13zM14 2h1v13H14zM3 6h9v1H3zM1 14h13v1H1z"
          />
          <path
            className="fill-[#1a181f] light:fill-[#0e0d10]"
            d="M1 13h1v1H1zM13 13h1v1H13zM4 1h7v5H4z"
          />
          <path
            className="fill-[#f6f1e7]"
            d="M3 9h9v1H3zM3 10h1v1H3zM3 11h9v1H3zM3 12h1v1H3zM10 12h2v1H10z"
          />
          <path className="fill-[#f9f6ef]" d="M3 8h10v1H3z" />
          <path className="fill-[#cac6bd]" d="M12 9h1v4H12zM3 13h10v1H3z" />
          <path className="fill-[#2e2a36]" d="M4 10h8v1H4zM4 12h6v1H4z" />
          <path className="fill-[#8d8a93]" d="M6 2h2v3H6z" />

          <m.g variants={doesPreferReducedMotion ? undefined : shutterVariants}>
            <path className="fill-[#2d2a35] light:fill-[#19171e]" d="M8 2h2v3H8z" />
            <path className="fill-[#c9d1dc]" d="M5 2h3v3H5zM10 2h1v3H10z" />
            <path className="fill-[#f5f8fc]" d="M4 1h7v1H4zM4 2h1v3H4z" />
            <path className="fill-[#979da5]" d="M4 5h7v1H4z" />
          </m.g>
        </m.g>
      </m.g>
    </m.svg>
  );
};

const leanTransition = { duration: 0.2, ease: attachmentMotion.ease };

const diskVariants = {
  idle: { y: 0, rotate: 0, transition: leanTransition },
  leaning: { y: -2, rotate: -8, transition: leanTransition },
} satisfies Variants;

const readVariants = {
  reading: { y: [0, -1, 0, -1, 0], transition: { duration: 0.72, ease: 'linear' } },
} satisfies Variants;

const shutterVariants = {
  reading: {
    x: [0, 3, 3, 0],
    transition: { duration: 0.72, times: [0, 0.33, 0.67, 1], ease: attachmentMotion.ease },
  },
} satisfies Variants;
