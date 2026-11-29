import { Button } from '@/components/ui/button';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

export default function ScrollableTable({ children }: { children: ReactNode }) {
    const boxRef = useRef<HTMLDivElement>(null);
    const [overflowing, setOverflowing] = useState(false);

    useEffect(() => {
        const box = boxRef.current;
        if (!box) {
            return;
        }

        const check = () => setOverflowing(box.scrollWidth > box.clientWidth + 1);
        check();

        const observer = new ResizeObserver(check);
        observer.observe(box);
        if (box.firstElementChild) {
            observer.observe(box.firstElementChild);
        }

        return () => observer.disconnect();
    }, []);

    const scroll = (direction: -1 | 1) => {
        const box = boxRef.current;
        if (box) {
            box.scrollBy({ left: direction * Math.max(160, box.clientWidth * 0.6), behavior: 'smooth' });
        }
    };

    return (
        <div>
            <div ref={boxRef} className="overflow-x-auto rounded-lg border">
                {children}
            </div>
            {overflowing && (
                <div className="mt-2 flex items-center justify-end gap-2">
                    <span className="text-muted-foreground mr-auto text-xs">Slide to see more columns</span>
                    <Button type="button" size="sm" variant="outline" onClick={() => scroll(-1)} aria-label="Scroll table left">
                        <ChevronLeft className="size-4" />
                    </Button>
                    <Button type="button" size="sm" variant="outline" onClick={() => scroll(1)} aria-label="Scroll table right">
                        <ChevronRight className="size-4" />
                    </Button>
                </div>
            )}
        </div>
    );
}
