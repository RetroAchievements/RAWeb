import type { Transition } from 'motion/react';

const ease = [0.23, 1, 0.32, 1] as const;

export const attachmentMotion = {
  ease,

  shake: {
    keyframes: [0, -3, 3, -2, 2, 0],
    transition: { duration: 0.28, ease } satisfies Transition,
  },

  clickIn: {
    keyframes: [-6, -3, 2, 0],
    transition: { duration: 0.24, ease } satisfies Transition,
  },
};
