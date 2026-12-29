<script setup>
// Pixel-art icons (pixelarticons) wrapped behind a small semantic map so usage is
// `<Icon name="search" />` and the icon set lives in one place. Icons inherit the
// surrounding font-size (1em) and currentColor.
import IconSearch from '~icons/pixelarticons/search';
import IconClose from '~icons/pixelarticons/close';
import IconPlay from '~icons/pixelarticons/play';
import IconStar from '~icons/pixelarticons/star';
import IconCheck from '~icons/pixelarticons/check';
import IconChevronUp from '~icons/pixelarticons/chevron-up';
import IconChevronDown from '~icons/pixelarticons/chevron-down';
import IconBriefcase from '~icons/pixelarticons/briefcase';
import IconClock from '~icons/pixelarticons/clock';
import IconUsers from '~icons/pixelarticons/users';
import IconReceipt from '~icons/pixelarticons/receipt';
import IconEdit from '~icons/pixelarticons/edit';
import IconTrash from '~icons/pixelarticons/trash';
import IconChart from '~icons/pixelarticons/chart';
import IconRepeat from '~icons/pixelarticons/repeat';
import IconLeaf from '~icons/pixelarticons/leaf';
import IconArrowLeft from '~icons/pixelarticons/arrow-left';
import IconArrowRight from '~icons/pixelarticons/arrow-right';
import IconDownload from '~icons/pixelarticons/download';
import IconMoreHorizontal from '~icons/pixelarticons/more-horizontal';
import IconWallet from '~icons/pixelarticons/wallet';
import IconUpload from '~icons/pixelarticons/upload';
import IconNote from '~icons/pixelarticons/note';
import IconFile from '~icons/pixelarticons/file-text';
import IconCreditCard from '~icons/pixelarticons/credit-card';
import IconHome from '~icons/pixelarticons/home';
import IconMenu from '~icons/pixelarticons/menu';

const MAP = {
  search: IconSearch,
  close: IconClose,
  play: IconPlay,
  star: IconStar,
  check: IconCheck,
  'chevron-up': IconChevronUp,
  'chevron-down': IconChevronDown,
  briefcase: IconBriefcase,
  clock: IconClock,
  users: IconUsers,
  receipt: IconReceipt,
  edit: IconEdit,
  trash: IconTrash,
  chart: IconChart,
  repeat: IconRepeat,
  leaf: IconLeaf,
  'arrow-left': IconArrowLeft,
  'arrow-right': IconArrowRight,
  download: IconDownload,
  'more-horizontal': IconMoreHorizontal,
  wallet: IconWallet,
  upload: IconUpload,
  note: IconNote,
  file: IconFile,
  'credit-card': IconCreditCard,
  home: IconHome,
  menu: IconMenu,
};

defineProps({ name: { type: String, required: true } });
</script>

<template>
  <component :is="MAP[name]" class="ico" aria-hidden="true" />
</template>
