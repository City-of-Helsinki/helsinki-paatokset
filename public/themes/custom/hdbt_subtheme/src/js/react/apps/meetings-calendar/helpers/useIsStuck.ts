import { type RefObject, useEffect, useState } from 'react';

// Tells whether a `position: sticky` element is currently stuck to its `top`
// offset. Reads the computed styles on every check, so a changing offset (the
// mobile language switcher) and breakpoints where the element is not sticky are
// handled too.
export const useIsStuck = (ref: RefObject<HTMLElement | null>): boolean => {
  const [isStuck, setIsStuck] = useState(false);

  useEffect(() => {
    let frame = 0;

    const check = () => {
      frame = 0;
      const element = ref.current;
      if (!element) {
        return;
      }
      const style = getComputedStyle(element);
      const top = Number.parseFloat(style.top);
      // Allow 1px for subpixel rounding.
      setIsStuck(style.position === 'sticky' && !Number.isNaN(top) && element.getBoundingClientRect().top <= top + 1);
    };

    const scheduleCheck = () => {
      if (!frame) {
        frame = window.requestAnimationFrame(check);
      }
    };

    check();
    window.addEventListener('scroll', scheduleCheck, { passive: true });
    window.addEventListener('resize', scheduleCheck);

    return () => {
      window.removeEventListener('scroll', scheduleCheck);
      window.removeEventListener('resize', scheduleCheck);
      if (frame) {
        window.cancelAnimationFrame(frame);
      }
    };
  }, [ref]);

  return isStuck;
};
