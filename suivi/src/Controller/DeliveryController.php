<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Delivery;
use App\Entity\SiloCheck;
use App\Entity\User;
use App\Form\Data\DeliveryData;
use App\Form\Data\SiloCheckData;
use App\Form\DeliveryType;
use App\Form\SiloCheckType;
use App\Monitoring\Charts;
use App\Monitoring\DeliverySummary;
use App\Monitoring\StockEstimator;
use App\Repository\DeliveryRepository;
use App\Repository\SiloCheckRepository;
use App\Touch\BoilerTimezone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

#[Route('/deliveries')]
#[IsGranted(User::ROLE_ADMIN, methods: ['POST'])]
final class DeliveryController extends AbstractController
{
    public function __construct(
        private readonly BoilerTimezone $timezone,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'app_deliveries', methods: ['GET'])]
    public function index(DeliveryRepository $deliveries, SiloCheckRepository $siloChecks, StockEstimator $estimator, Charts $charts): Response
    {
        $list = $deliveries->chronological();

        return $this->render('delivery/index.html.twig', [
            'deliveries' => array_reverse($list),
            'summary' => DeliverySummary::from($list),
            'prices' => [] === $list ? null : $charts->deliveryPrices($list),
            'stock' => $estimator->estimate($list),
            'siloChecks' => array_reverse($siloChecks->chronological()),
        ]);
    }

    #[Route('/silo', name: 'app_silo_check_new', methods: ['GET', 'POST'])]
    public function createSiloCheck(Request $request, EntityManagerInterface $entityManager): Response
    {
        $data = SiloCheckData::on($this->today());
        $form = $this->createForm(SiloCheckType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($data->toSiloCheck());
            $entityManager->flush();
            $this->addFlash('success', t('flash.silo_check_saved'));

            return $this->redirectToRoute('app_deliveries', ['_fragment' => 'stock']);
        }

        return $this->render('delivery/silo.html.twig', ['form' => $form]);
    }

    #[Route('/silo/{id}/delete', name: 'app_silo_check_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteSiloCheck(SiloCheck $siloCheck, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('delete-silo-check-'.$siloCheck->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', t('flash.silo_check_confirmation_expired'));

            return $this->redirectToRoute('app_deliveries', ['_fragment' => 'stock']);
        }

        $entityManager->remove($siloCheck);
        $entityManager->flush();
        $this->addFlash('success', t('flash.silo_check_deleted'));

        return $this->redirectToRoute('app_deliveries', ['_fragment' => 'stock']);
    }

    #[Route('/new', name: 'app_delivery_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        return $this->form($request, $entityManager, DeliveryData::on($this->today()), null, t('delivery.new'), t('flash.delivery_added'));
    }

    #[Route('/{id}/edit', name: 'app_delivery_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Delivery $delivery, Request $request, EntityManagerInterface $entityManager): Response
    {
        return $this->form($request, $entityManager, DeliveryData::from($delivery), $delivery, t('delivery.edit'), t('flash.delivery_changed'));
    }

    #[Route('/{id}/delete', name: 'app_delivery_delete', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function delete(Delivery $delivery, Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('delivery/delete.html.twig', ['delivery' => $delivery, 'expired' => false]);
        }

        if (!$this->isCsrfTokenValid('delete-delivery-'.$delivery->getId(), $request->request->getString('_token'))) {
            return $this->render('delivery/delete.html.twig', ['delivery' => $delivery, 'expired' => true], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $entityManager->remove($delivery);
        $entityManager->flush();
        $this->addFlash('success', t('flash.delivery_deleted'));

        return $this->redirectToRoute('app_deliveries');
    }

    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->clock->withTimeZone($this->timezone)->now()->format('Y-m-d'));
    }

    private function form(Request $request, EntityManagerInterface $entityManager, DeliveryData $data, ?Delivery $delivery, TranslatableMessage $title, TranslatableMessage $confirmation): Response
    {
        $form = $this->createForm(DeliveryType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->persist($delivery instanceof Delivery ? $data->applyTo($delivery) : $data->toDelivery());
                $entityManager->flush();
                $this->addFlash('success', $confirmation);

                return $this->redirectToRoute('app_deliveries');
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError($this->translator->trans('delivery.duplicate')));
            }
        }

        return $this->render('delivery/form.html.twig', ['form' => $form, 'title' => $title, 'delivery' => $delivery]);
    }
}
