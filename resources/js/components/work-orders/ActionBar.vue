<script setup lang="ts">
/**
 * Actions of the technician. On wide screens they are buttons under the
 * header; on a phone the bar is fixed at the bottom of the screen with the
 * main actions at hand and the rest in a "Más" menu.
 */
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { BarAction } from '@/types';
import { Link } from '@inertiajs/vue3';
import { Ellipsis } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ actions: BarAction[] }>();

// The menu closes first and then the dialog opens, so focus and scroll lock do not get stuck.
function later(action: BarAction): void {
    setTimeout(() => action.onClick?.(), 0);
}

const primary = computed(() => props.actions.filter((action) => action.primary));
const secondary = computed(() => props.actions.filter((action) => !action.primary));
const normal = computed(() => secondary.value.filter((action) => !action.destructive));
const destructive = computed(() => secondary.value.filter((action) => action.destructive));
</script>

<template>
    <div>
        <!-- Wide screens -->
        <div class="hidden flex-wrap gap-2 md:flex" role="toolbar" :aria-label="$t('work_orders.actions.bar_label')">
            <template v-for="action in actions" :key="action.key">
                <Button v-if="action.href" :variant="action.primary ? 'default' : 'outline'" as-child>
                    <Link :href="action.href">
                        <component :is="action.icon" aria-hidden="true" />
                        {{ action.label }}
                    </Link>
                </Button>
                <Button
                    v-else
                    :variant="action.primary ? 'default' : 'outline'"
                    :class="action.destructive ? 'text-destructive hover:text-destructive dark:text-red-400' : undefined"
                    @click="action.onClick?.()"
                >
                    <component :is="action.icon" aria-hidden="true" />
                    {{ action.label }}
                </Button>
            </template>
        </div>

        <!-- Phone: fixed bar at the bottom -->
        <div
            class="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-2px_8px_rgba(0,0,0,0.08)] backdrop-blur md:hidden"
            role="toolbar"
            :aria-label="$t('work_orders.actions.bar_label')"
        >
            <div class="mx-auto flex max-w-xl items-stretch gap-2">
                <template v-for="action in primary.slice(0, 2)" :key="action.key">
                    <Button v-if="action.href" class="h-11 flex-1" as-child>
                        <Link :href="action.href">
                            <component :is="action.icon" aria-hidden="true" />
                            {{ action.label }}
                        </Link>
                    </Button>
                    <Button v-else class="h-11 flex-1" @click="action.onClick?.()">
                        <component :is="action.icon" aria-hidden="true" />
                        {{ action.label }}
                    </Button>
                </template>

                <DropdownMenu v-if="secondary.length + Math.max(0, primary.length - 2) > 0">
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline" class="h-11 flex-1" :aria-label="$t('work_orders.actions.more')">
                            <Ellipsis aria-hidden="true" />
                            {{ $t('work_orders.actions.more') }}
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" side="top" class="min-w-56">
                        <template v-for="action in [...primary.slice(2), ...normal]" :key="action.key">
                            <DropdownMenuItem v-if="action.href" as-child class="h-11">
                                <Link :href="action.href">
                                    <component :is="action.icon" class="mr-2 size-4" aria-hidden="true" />
                                    {{ action.label }}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem v-else class="h-11" @select="later(action)">
                                <component :is="action.icon" class="mr-2 size-4" aria-hidden="true" />
                                {{ action.label }}
                            </DropdownMenuItem>
                        </template>
                        <DropdownMenuSeparator v-if="destructive.length > 0 && normal.length + primary.slice(2).length > 0" />
                        <DropdownMenuItem
                            v-for="action in destructive"
                            :key="action.key"
                            class="h-11 text-destructive focus:text-destructive dark:text-red-400"
                            @select="later(action)"
                        >
                            <component :is="action.icon" class="mr-2 size-4" aria-hidden="true" />
                            {{ action.label }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
    </div>
</template>
